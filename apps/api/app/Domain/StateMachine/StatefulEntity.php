<?php

namespace App\Domain\StateMachine;

use BackedEnum;

interface StatefulEntity
{
    public function getStateAttributeName(): string;

    public function getCurrentState(): BackedEnum;

    public function getAuditUuid(): string;

    public function getStateMachine(): StateMachineInterface;
}
