<?php

namespace App\Enums;

enum PlatformRole: string
{
    case Member = 'member';
    case Moderator = 'moderator';
    case Admin = 'admin';
}
