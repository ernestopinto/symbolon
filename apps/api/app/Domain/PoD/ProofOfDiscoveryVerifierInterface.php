<?php

namespace App\Domain\PoD;

use App\Models\Discovery;
use App\Models\DiscoveryEvidence;

interface ProofOfDiscoveryVerifierInterface
{
    public function verify(Discovery $discovery, DiscoveryEvidence $seekerEvidence): PoDDecision;
}
