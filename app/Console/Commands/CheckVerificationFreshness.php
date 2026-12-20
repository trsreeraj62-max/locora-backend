<?php

namespace App\Console\Commands;

use App\Models\Place;
use App\Models\Role;
use App\Models\User;
use App\Models\VerificationRecord;
use Illuminate\Console\Command;

class CheckVerificationFreshness extends Command
{
    protected $signature = 'locora:check-verification-freshness';

    protected $description = 'Apply 6-month (Needs Re-check) and 12-month (Outdated) verification freshness rules to destinations.';

    public function handle(): int
    {
        $now = now();
        $sixMonthsAgo = $now->copy()->subMonths(6);
        $twelveMonthsAgo = $now->copy()->subMonths(12);

        $adminId = User::whereHas('role', fn ($q) => $q->where('slug', Role::ADMIN))->value('id');

        $outdatedCount = 0;
        $recheckCount = 0;

        Place::whereIn('verification_status', [Place::STATUS_APPROVED, Place::STATUS_REVERIFICATION])
            ->whereNotNull('verified_at')
            ->where('verified_at', '<=', $twelveMonthsAgo)
            ->chunkById(100, function ($places) use (&$outdatedCount, $adminId) {
                foreach ($places as $place) {
                    $prev = $place->verification_status;
                    $place->update(['verification_status' => Place::STATUS_OUTDATED]);
                    VerificationRecord::create([
                        'verifiable_type' => Place::class,
                        'verifiable_id' => $place->id,
                        'admin_id' => $adminId,
                        'action' => 'auto_outdated_12m',
                        'previous_status' => $prev,
                        'new_status' => Place::STATUS_OUTDATED,
                        'reason' => 'Destination exceeded 12 months since last verification.',
                    ]);
                    $outdatedCount++;
                }
            });

        Place::where('verification_status', Place::STATUS_APPROVED)
            ->whereNotNull('verified_at')
            ->where('verified_at', '<=', $sixMonthsAgo)
            ->where('verified_at', '>', $twelveMonthsAgo)
            ->chunkById(100, function ($places) use (&$recheckCount, $adminId) {
                foreach ($places as $place) {
                    $prev = $place->verification_status;
                    $place->update(['verification_status' => Place::STATUS_REVERIFICATION]);
                    VerificationRecord::create([
                        'verifiable_type' => Place::class,
                        'verifiable_id' => $place->id,
                        'admin_id' => $adminId,
                        'action' => 'auto_recheck_6m',
                        'previous_status' => $prev,
                        'new_status' => Place::STATUS_REVERIFICATION,
                        'reason' => 'Destination exceeded 6 months since last verification and needs re-check.',
                    ]);
                    $recheckCount++;
                }
            });

        $this->info("Freshness check complete: {$recheckCount} marked Needs Re-check, {$outdatedCount} marked Outdated.");

        return self::SUCCESS;
    }
}
