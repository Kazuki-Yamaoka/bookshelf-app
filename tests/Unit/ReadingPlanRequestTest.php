<?php

namespace Tests\Unit;

use App\Http\Requests\StoreReadingPlanRequest;
use App\Http\Requests\UpdateReadingPlanRequest;
use PHPUnit\Framework\TestCase;

/**
 * StoreReadingPlanRequest と UpdateReadingPlanRequest の認可判定・ルール・メッセージを検証するUnitテスト
 */
class ReadingPlanRequestTest extends TestCase
{
    /**
     * authorize() が true を返すか確認
     */
    public function test_authorize_returns_true_for_store_and_update_requests(): void
    {
        $storeRequest = new StoreReadingPlanRequest();
        $updateRequest = new UpdateReadingPlanRequest();

        $this->assertTrue($storeRequest->authorize());
        $this->assertTrue($updateRequest->authorize());
    }

    /**
     * StoreReadingPlanRequest の rules() と messages() に必要なキーが定義されているか確認
     */
    public function test_store_request_rules_and_messages_contain_expected_keys(): void
    {
        $request = new StoreReadingPlanRequest();
        $rules = $request->rules();
        $messages = $request->messages();

        $this->assertArrayHasKey('book_id', $rules);
        $this->assertArrayHasKey('book_id.required', $messages);
        $this->assertArrayHasKey('book_id.exists', $messages);
    }

    /**
     * UpdateReadingPlanRequest の rules() と messages() に必要なキーが定義されているか確認
     */
    public function test_update_request_rules_and_messages_contain_expected_keys(): void
    {
        $request = new UpdateReadingPlanRequest();
        $rules = $request->rules();
        $messages = $request->messages();

        $this->assertNotEmpty($rules);
        $this->assertIsArray($messages);
    }
}