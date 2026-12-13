<?php

declare(strict_types=1);

namespace App\Authorization;

/**
 * What a tenant user may do (rulebook 03: permission-based policies).
 * Policies and gates check permissions, never role names, so roles can be
 * reshaped without touching the checks.
 */
enum Permission: string
{
    case UsersView = 'users.view';
    case UsersManage = 'users.manage';
    case RolesAssign = 'roles.assign';
    case OwnersAssign = 'roles.assign_owner';
    case AuditView = 'audit.view';
    case AuditExport = 'audit.export';
    case SettingsManage = 'settings.manage';
    case BillingView = 'billing.view';
    case BillingManage = 'billing.manage';
    case CallsHandle = 'calls.handle';
    case CallsMonitor = 'calls.monitor';
    case RecordingsListen = 'recordings.listen';
    case RecordingsDownload = 'recordings.download';
    case QualityReview = 'quality.review';
    case ReportsView = 'reports.view';
    case RoutingManage = 'routing.manage';
}
