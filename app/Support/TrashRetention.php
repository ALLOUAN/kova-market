<?php

namespace App\Support;

/**
 * How long a deleted element waits in the back-office "Corbeille" before going for good (App\Models\Concerns\GoesToTrash).
 */
final class TrashRetention
{
    public const DAYS = 30;
}
