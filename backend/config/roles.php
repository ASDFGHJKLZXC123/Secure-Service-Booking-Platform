<?php

use App\Enums\UserRole;

return [
    'default' => UserRole::Customer->value,
    'available' => array_map(
        static fn (UserRole $role): string => $role->value,
        UserRole::cases(),
    ),
];
