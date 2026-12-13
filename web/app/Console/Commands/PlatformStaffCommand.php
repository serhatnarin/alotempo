<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\PlatformStaff;
use App\Platform\PlatformAudit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Adds a person to, or disables them on, the platform console allow-list
 * (ADR-0048). Run as an operations request (ADR-0047); people are named
 * only by their opaque IAM Identity Center user id, never by e-mail.
 */
#[Signature('platform:staff {action : allow or disable} {user : IAM Identity Center user id}')]
#[Description('Allow or disable a platform console staff member')]
final class PlatformStaffCommand extends Command
{
    public function handle(PlatformAudit $audit): int
    {
        $action = $this->argument('action');
        $userId = $this->argument('user');
        if (! in_array($action, ['allow', 'disable'], true) || preg_match('/^[0-9a-f-]{10,64}$/', $userId) !== 1) {
            $this->components->error('Use: platform:staff allow|disable <Identity Center user id>.');

            return self::INVALID;
        }

        $staff = PlatformStaff::query()->where('identity_center_user_id', $userId)->first();

        if ($action === 'allow') {
            if ($staff === null) {
                $staff = PlatformStaff::query()->create(['identity_center_user_id' => $userId]);
            } elseif ($staff->disabled_at !== null) {
                $staff->forceFill(['disabled_at' => null])->save();
            } else {
                $this->components->info('Already allowed.');

                return self::SUCCESS;
            }
            $audit->record('platform.staff.allowed', null, target: $staff);
            $this->components->info("Allowed staff {$staff->id}.");

            return self::SUCCESS;
        }

        if ($staff === null || $staff->disabled_at !== null) {
            $this->components->info('Not an active staff member; nothing to do.');

            return self::SUCCESS;
        }
        $staff->forceFill(['disabled_at' => now()])->save();
        $audit->record('platform.staff.disabled', null, target: $staff);
        $this->components->info("Disabled staff {$staff->id}.");

        return self::SUCCESS;
    }
}
