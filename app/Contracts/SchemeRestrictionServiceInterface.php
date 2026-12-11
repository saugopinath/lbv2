<?php

namespace App\Contracts;

use App\Models\User;

interface SchemeRestrictionServiceInterface
{
    public static function clearCache(): void;

    public function resolveLocationContext(?int $applicationId = null): array;

    public function isAllowed(string|int $permission, int $schemeId, ?User $user = null, array $location = []): bool;

    public function evaluateAccess(
        string|int $permission,
        int $schemeId,
        ?User $user = null,
        array $location = [],
        ?int $applicationId = null,
        ?string $aadhaarToken = null,
        ?int $entryType = null
    ): array;
}
