<?php

declare(strict_types=1);

namespace App\Authorization;

/**
 * Tenant-scoped roles (rulebook 03). The permission sets are the single
 * source of truth for what each role can do; a user's permissions are the
 * union of their roles'.
 */
enum Role: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Supervisor = 'supervisor';
    case QualityAnalyst = 'qa';
    case Agent = 'agent';
    case Billing = 'billing';
    case ReadOnly = 'read_only';

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => Permission::cases(),
            self::Admin => [
                Permission::UsersView, Permission::UsersManage, Permission::RolesAssign,
                Permission::AuditView, Permission::AuditExport, Permission::SettingsManage,
                Permission::BillingView, Permission::CallsMonitor, Permission::RecordingsListen,
                Permission::RecordingsDownload, Permission::QualityReview, Permission::ReportsView,
                Permission::RoutingManage,
            ],
            self::Supervisor => [
                Permission::UsersView, Permission::CallsHandle, Permission::CallsMonitor,
                Permission::RecordingsListen, Permission::QualityReview, Permission::ReportsView,
            ],
            self::QualityAnalyst => [Permission::RecordingsListen, Permission::QualityReview, Permission::ReportsView],
            self::Agent => [Permission::CallsHandle],
            self::Billing => [Permission::BillingView, Permission::BillingManage, Permission::ReportsView],
            self::ReadOnly => [Permission::UsersView, Permission::ReportsView],
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $role): string => $role->value, self::cases());
    }
}
