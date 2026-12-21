<?php

namespace App\Console\Commands;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class MarkExpiredReadingPlans extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'reading-plans:mark-expired';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '期日を過ぎた未完了の読書計画を期限切れ（Expired）に更新する';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $today = CarbonImmutable::today();

        DB::beginTransaction();

        try {
            $updatedCount = ReadingPlan::query()
                ->where('status', '!=', ReadingPlanStatus::Completed->value)
                ->whereDate('target_date', '<', $today->toDateString())
                ->update([
                    'status' => ReadingPlanStatus::Expired->value,
                ]);

            DB::commit();

            $this->info("期限切れ更新が完了しました。更新件数: {$updatedCount}件");

            return self::SUCCESS;
        } catch (Throwable $e) {
            DB::rollBack();

            $this->error('期限切れステータス更新でエラーが発生しました: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
