<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class RecordLastUsedAtTest extends TestCase
{
    use RefreshDatabase;

    /** 指定した日時(UTC)に、ログイン済みユーザーとしてAPIを使う */
    private function useApiAt(User $user, string $utcDateTime): void
    {
        $this->travelTo(Carbon::parse($utcDateTime, 'UTC'));

        $this->actingAs($user->refresh());

        $this->spaGet('/api/spa/user')->assertStatus(200);
    }

    /** @return TestResponse<\Illuminate\Http\Response> */
    private function spaGet(string $url): TestResponse
    {
        return $this->withHeader('Referer', 'http://localhost')
            ->getJson($url);
    }

    /**
     * @param  array<string, string>  $data
     * @return TestResponse<\Illuminate\Http\Response>
     */
    private function spaPost(string $url, array $data): TestResponse
    {
        return $this->withHeader('Referer', 'http://localhost')
            ->postJson($url, $data);
    }

    private function assertLastUsedAt(User $user, ?string $expected): void
    {
        $this->assertSame($expected, $user->refresh()->last_used_at?->toDateTimeString());
    }

    // --- 記録される ---

    public function test_未記録のユーザーが使うと最終利用日時が記録されること(): void
    {
        $user = User::factory()->create();

        $this->useApiAt($user, '2026-01-10 03:00:00');

        $this->assertLastUsedAt($user, '2026-01-10 03:00:00');
    }

    public function test_日本時間の0時をまたぐと更新されること(): void
    {
        $user = User::factory()->create();

        $this->useApiAt($user, '2026-01-10 14:59:59');
        $this->useApiAt($user, '2026-01-10 15:00:00');

        $this->assertLastUsedAt($user, '2026-01-10 15:00:00');
    }

    public function test_ログインすると記録されること(): void
    {
        $user = User::factory()->create();
        $this->travelTo(Carbon::parse('2026-01-10 03:00:00', 'UTC'));

        $this->spaPost('/api/spa/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(200);

        $this->assertLastUsedAt($user, '2026-01-10 03:00:00');
    }

    public function test_新規登録すると記録されること(): void
    {
        $this->travelTo(Carbon::parse('2026-01-10 03:00:00', 'UTC'));

        $this->spaPost('/api/spa/register', [
            'name' => 'テストユーザー',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertStatus(200);

        $this->assertLastUsedAt(User::where('email', 'test@example.com')->firstOrFail(), '2026-01-10 03:00:00');
    }

    // --- 記録されない ---

    public function test_同じ日の2回目以降の利用では更新されないこと(): void
    {
        $user = User::factory()->create();

        $this->useApiAt($user, '2026-01-10 03:00:00');
        $this->useApiAt($user, '2026-01-10 10:00:00');

        $this->assertLastUsedAt($user, '2026-01-10 03:00:00');
    }

    public function test_協定世界時の日付が変わっても日本時間で同じ日なら更新されないこと(): void
    {
        $user = User::factory()->create();

        $this->useApiAt($user, '2026-01-10 23:59:59');
        $this->useApiAt($user, '2026-01-11 00:00:00');

        $this->assertLastUsedAt($user, '2026-01-10 23:59:59');
    }

    public function test_記録してもupdated_atは変わらないこと(): void
    {
        $this->travelTo(Carbon::parse('2026-01-01 00:00:00', 'UTC'));
        $user = User::factory()->create();

        $this->useApiAt($user, '2026-01-10 03:00:00');

        $this->assertLastUsedAt($user, '2026-01-10 03:00:00');
        $this->assertSame('2026-01-01 00:00:00', $user->updated_at?->toDateTimeString());
    }

    public function test_未認証のリクエストでは記録されないこと(): void
    {
        $user = User::factory()->create();

        $this->spaGet('/api/spa/user')->assertStatus(401);

        $this->assertLastUsedAt($user, null);
    }

    public function test_ログインに失敗すると記録されないこと(): void
    {
        $user = User::factory()->create();

        $this->spaPost('/api/spa/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertStatus(401);

        $this->assertLastUsedAt($user, null);
    }

    // --- 記録に失敗した場合 ---

    public function test_記録に失敗しても本来のレスポンスが返り例外が報告されること(): void
    {
        Exceptions::fake();
        $user = User::factory()->create();
        User::updating(function (): void {
            throw new RuntimeException('最終利用日時の記録に失敗');
        });

        $this->useApiAt($user, '2026-01-10 03:00:00');

        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === '最終利用日時の記録に失敗');
        $this->assertLastUsedAt($user, null);
    }
}
