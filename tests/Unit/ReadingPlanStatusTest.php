<?php

namespace Tests\Unit;

use App\Enums\ReadingPlanStatus;
use PHPUnit\Framework\TestCase;

/**
 * ReadingPlanStatus Enumのラベル・バッジクラス・文字列変換（tryFrom）を検証するUnitテスト
 */
class ReadingPlanStatusTest extends TestCase
{
    /**
     * 各ステータスに対応する日本語ラベルが返るか確認
     */
    public function test_labels_are_returned_for_all_statuses(): void
    {
        $this->assertSame('進行中', ReadingPlanStatus::InProgress->label());
        $this->assertSame('期限切れ', ReadingPlanStatus::Expired->label());
        $this->assertSame('完了', ReadingPlanStatus::Completed->label());
    }

    /**
     * 各ステータスに対応するバッジ用CSSクラスが空でなく返るか確認
     */
    public function test_badge_classes_are_returned_for_all_statuses(): void
    {
        $this->assertNotEmpty(ReadingPlanStatus::InProgress->badgeClass());
        $this->assertNotEmpty(ReadingPlanStatus::Expired->badgeClass());
        $this->assertNotEmpty(ReadingPlanStatus::Completed->badgeClass());
    }

    /**
     * 文字列からEnumへの変換（tryFrom）が正常値・不正値それぞれで期待通り動くか確認
     */
    public function test_try_from_returns_expected_enum_or_null(): void
    {
        $this->assertSame(ReadingPlanStatus::InProgress, ReadingPlanStatus::tryFrom('in_progress'));
        $this->assertSame(ReadingPlanStatus::Expired, ReadingPlanStatus::tryFrom('expired'));
        $this->assertSame(ReadingPlanStatus::Completed, ReadingPlanStatus::tryFrom('completed'));
        $this->assertNull(ReadingPlanStatus::tryFrom('invalid_status'));
    }
}
