<?php

namespace App\Enums;

enum IntegrationStatus: string
{
    case PENDING = 'pending';
    case SUCCESS = 'success';
    case FAILED = 'failed';
}
