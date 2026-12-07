<?php

namespace App\Services;

use App\Helpers\DutyWorkFlowPermissionHelper;
use App\Models\BeneficiaryContactDetail;
use App\Models\OfficeMaster;
use App\Models\Permission;
use App\Models\SchemePermissionSetting;
use App\Models\User;

class SchemeRestrictionService
{
    /**
     * In-memory per-request cache keyed by "schemeId:permissionId".
     */
    private static array $ruleCache = [];

    public static function clearCache(): void
    {
        self::$ruleCache = [];
    }

    /**
     * Resolves the effective LGD location array from the user's active duty office
     * and (when acting on an application) the applicant's BeneficiaryContactDetail.
     */
    public function resolveLocationContext(?int $applicationId = null): array
    {
        $location = [];

        $duty = DutyWorkFlowPermissionHelper::getCurrentDuty();
        $officeId = !empty($duty['office_id']) ? (int) $duty['office_id'] : null;

        if ($officeId) {
            $office = OfficeMaster::select([
                'id', 'district_id', 'subdivision_id', 'block_id',
                'municipalitiy_id', 'panchayat_id', 'ward_id',
            ])->find($officeId);

            if ($office) {
                if ($office->district_id) {
                    $location['district_id'] = (int) $office->district_id;
                }
                if ($office->subdivision_id) {
                    $location['subdivision_id'] = (int) $office->subdivision_id;
                }
                if ($office->block_id) {
                    $location['rural_urban'] = 2;
                    $location['block_id'] = (int) $office->block_id;
                    if ($office->panchayat_id) {
                        $location['gp_id'] = (int) $office->panchayat_id;
                    }
                } elseif ($office->municipalitiy_id) {
                    $location['rural_urban'] = 1;
                    $location['municipality_id'] = (int) $office->municipalitiy_id;
                    if ($office->ward_id) {
                        $location['ward_id'] = (int) $office->ward_id;
                    }
                }
            }
        }

        if ($applicationId) {
            $contact = BeneficiaryContactDetail::select([
                'application_id', 'district_id',
                'rural_urban', 'blockurban', 'gpward',
            ])->find($applicationId);

            if ($contact) {
                if ($contact->district_id) {
                    $location['district_id'] = (int) $contact->district_id;
                }
                if ($contact->rural_urban) {
                    $ru = (int) $contact->rural_urban;
                    $location['rural_urban'] = $ru;
                    if ($ru === 2) {
                        unset($location['municipality_id'], $location['ward_id']);
                        if ($contact->blockurban) {
                            $location['block_id'] = (int) $contact->blockurban;
                        }
                        if ($contact->gpward) {
                            $location['gp_id'] = (int) $contact->gpward;
                        }
                    } elseif ($ru === 1) {
                        unset($location['block_id'], $location['gp_id']);
                        if ($contact->blockurban) {
                            $location['municipality_id'] = (int) $contact->blockurban;
                            $subdivId = \App\Models\Municipality::where('id', (int) $contact->blockurban)->value('subdivision_id');
                            if ($subdivId) {
                                $location['subdivision_id'] = (int) $subdivId;
                            }
                        }
                        if ($contact->gpward) {
                            $location['ward_id'] = (int) $contact->gpward;
                        }
                    }
                }
            }
        }

        return $location;
    }

    /**
     * Determines if the given permission is allowed for the scheme, user, and location.
     * Evaluates matching active rules by specificity (User > GP/Ward > Block/Muni > Subdivision > District > Scheme-wide).
     */
    public function isAllowed(string|int $permission, int $schemeId, ?User $user = null, array $location = []): bool
    {
        $permissionId = is_int($permission) || ctype_digit((string) $permission)
            ? (int) $permission
            : Permission::where('name', (string) $permission)->value('id');

        if (!$permissionId) {
            return true;
        }

        $rules = $this->getActiveRules($schemeId, $permissionId);
        if ($rules->isEmpty()) {
            return true;
        }

        $userId = $user?->id;
        $bestScore = -1;
        $bestRule = null;

        foreach ($rules as $rule) {
            if (!$this->matchesContext($rule, $userId, $location)) {
                continue;
            }

            $score = $this->calculateSpecificityScore($rule);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestRule = $rule;
            }
        }

        if (!$bestRule) {
            return true;
        }

        return (int) $bestRule->is_restricted === 0;
    }

    private function getActiveRules(int $schemeId, int $permissionId)
    {
        $cacheKey = "{$schemeId}:{$permissionId}";

        if (!isset(self::$ruleCache[$cacheKey])) {
            self::$ruleCache[$cacheKey] = SchemePermissionSetting::active()
                ->where('scheme_id', $schemeId)
                ->where('permission_id', $permissionId)
                ->get();
        }

        return self::$ruleCache[$cacheKey];
    }

    private function matchesContext(SchemePermissionSetting $rule, ?int $userId, array $location): bool
    {
        if (!is_null($rule->user_id) && (int) $rule->user_id !== (int) $userId) {
            return false;
        }

        $scopeKeys = ['district_id', 'subdivision_id', 'rural_urban', 'block_id', 'municipality_id', 'gp_id', 'ward_id'];

        foreach ($scopeKeys as $key) {
            if (!is_null($rule->{$key})) {
                $contextVal = $location[$key] ?? null;
                if ($contextVal === null || (int) $rule->{$key} !== (int) $contextVal) {
                    return false;
                }
            }
        }

        return true;
    }

    private function calculateSpecificityScore(SchemePermissionSetting $rule): int
    {
        $score = 1; // Scheme-wide base

        if (!is_null($rule->user_id)) {
            $score += 100;
        }
        if (!is_null($rule->gp_id) || !is_null($rule->ward_id)) {
            $score += 50;
        }
        if (!is_null($rule->block_id) || !is_null($rule->municipality_id)) {
            $score += 40;
        }
        if (!is_null($rule->subdivision_id)) {
            $score += 30;
        }
        if (!is_null($rule->district_id)) {
            $score += 20;
        }
        if (!is_null($rule->rural_urban)) {
            $score += 5;
        }

        return $score;
    }
}
