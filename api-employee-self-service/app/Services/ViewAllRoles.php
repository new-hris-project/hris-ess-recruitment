<?php

namespace App\Services;

/**
 * Who sees the IDP / Talent Development / data of every employee. Before, the lists roles_00_idp_all, roles_00_td_all and
 * roles_00_employees_all of the informance database, which does not go to the new HRIS (the user, 10-12-2026). Now HRIS User
 * Group decides (GET {HRIS_ESS_URL}/role-holders, RoleHolders::VIEW_ROLES there): the users whose group opens the menu IDP,
 * Talent Development or Facecard. Without an answer from HRIS nobody sees all (everyone still sees self and team).
 */
class ViewAllRoles
{
    public const IDP = 'ess.idp.view_all';

    public const TALENT_DEVELOPMENT = 'ess.talent_development.view_all';

    public const EMPLOYEES = 'ess.employees.view_all';

    public function __construct(private AccessKeyService $access)
    {
    }

    public function idp(string $nik): bool
    {
        return $this->has(self::IDP, $nik);
    }

    public function talentDevelopment(string $nik): bool
    {
        return $this->has(self::TALENT_DEVELOPMENT, $nik);
    }

    public function employees(string $nik): bool
    {
        return $this->has(self::EMPLOYEES, $nik);
    }

    private function has(string $key, string $nik): bool
    {
        return $nik !== '' && in_array($nik, $this->access->holders($key), true);
    }
}
