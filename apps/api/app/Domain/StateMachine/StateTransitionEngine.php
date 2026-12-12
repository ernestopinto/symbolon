<?php

namespace App\Domain\StateMachine;

use App\Models\StateTransition;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class StateTransitionEngine
{
    public function canTransition(StateMachineInterface $machine, BackedEnum $from, BackedEnum $to): bool
    {
        $map = $machine->allowedTransitions();
        $allowed = $map[(string) $from->value] ?? [];

        return in_array((string) $to->value, $allowed, true);
    }

    /**
     * Atomically validates, transitions, and logs a stateful entity transition.
     *
     * @template TModel of Model&StatefulEntity
     *
     * @param  TModel  $entity
     * @param  array<string, mixed>  $metadata
     * @param  (callable(TModel): void)|null  $guard
     *
     * @throws InvalidStateTransitionException
     */
    public function transition(
        Model&StatefulEntity $entity,
        BackedEnum $to,
        ?User $actor = null,
        ?string $reason = null,
        array $metadata = [],
        ?callable $guard = null,
    ): StateTransition {
        return DB::transaction(function () use ($entity, $to, $actor, $reason, $metadata, $guard): StateTransition {
            /** @var Model&StatefulEntity $locked */
            $locked = $entity->newQuery()
                ->whereKey($entity->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $machine = $locked->getStateMachine();
            $from = $locked->getCurrentState();

            if (! $this->canTransition($machine, $from, $to)) {
                throw InvalidStateTransitionException::forStates($machine->entityType(), $from, $to);
            }

            if ($guard !== null) {
                $guard($locked);
            }

            $column = $locked->getStateAttributeName();
            $locked->setAttribute($column, $to);
            $locked->save();

            $audit = new StateTransition;
            $audit->entity_type = $machine->entityType();
            $audit->entity_id = (int) $locked->getKey();
            $audit->entity_uuid = $locked->getAuditUuid();
            $audit->from_state = (string) $from->value;
            $audit->to_state = (string) $to->value;
            $audit->actor_user_id = $actor?->id;
            $audit->reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
            $audit->metadata = $metadata;
            $audit->save();

            $entity->setAttribute($column, $to);

            return $audit;
        });
    }
}
