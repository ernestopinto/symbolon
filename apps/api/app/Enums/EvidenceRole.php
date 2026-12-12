<?php

namespace App\Enums;

enum EvidenceRole: string
{
    case IssuerPlacement = 'issuer_placement';
    case SeekerClaim = 'seeker_claim';
}
