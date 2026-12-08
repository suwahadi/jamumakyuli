<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Models\User;
use App\Services\Payments\ManualTransferSettings;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ManualTransferModelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake();
    }

    public function test_awaiting_verification_status(): void
    {
        $status = OrderStatus::AWAITING_VERIFICATION;

        $this->assertSame('menunggu_verifikasi', $status->value);
        $this->assertSame('Menunggu Verifikasi', $status->label());
        $this->assertSame('indigo', $status->color());
        $this->assertNotContains($status, OrderStatus::berpenghasilan());
    }

    public function test_uses_manual_transfer_rules(): void
    {
        $transferPending = Order::factory()->transfer()->create();
        $midtransPending = Order::factory()->create(['payment_method' => PaymentMethod::MIDTRANS]);
        $legacyPaid = Order::factory()->paid()->create(['payment_method' => null]);

        $this->assertTrue($transferPending->usesManualTransfer());
        $this->assertTrue($midtransPending->usesManualTransfer());
        $this->assertFalse($legacyPaid->usesManualTransfer());

        config(['storefront.payment.midtrans' => true]);

        $this->assertFalse($midtransPending->usesManualTransfer());
        $this->assertTrue($transferPending->usesManualTransfer());
    }

    public function test_accepts_payment_proof_only_when_open(): void
    {
        $this->assertTrue(Order::factory()->transfer()->create()->acceptsPaymentProof());
        $this->assertTrue(Order::factory()->awaitingVerification()->create()->acceptsPaymentProof());
        $this->assertFalse(Order::factory()->transfer()->paid()->create()->acceptsPaymentProof());
        $this->assertFalse(Order::factory()->transfer()->create(['status' => OrderStatus::CANCELLED])->acceptsPaymentProof());
    }

    public function test_has_payment_proof(): void
    {
        $this->assertTrue(Order::factory()->awaitingVerification()->create()->hasPaymentProof());
        $this->assertFalse(Order::factory()->transfer()->create()->hasPaymentProof());
    }

    public function test_payment_due_at_follows_expiry_setting(): void
    {
        SettingService::set('expiry_order', '1440');
        $order = Order::factory()->transfer()->create();

        $this->assertTrue($order->paymentDueAt()->equalTo($order->created_at->copy()->addMinutes(1440)));
    }

    public function test_amount_before_unique_code(): void
    {
        $order = Order::factory()->transfer()->create(['grand_total' => 250137, 'unique_code' => 137]);

        $this->assertSame(250000, $order->amountBeforeUniqueCode());
    }

    public function test_payment_method_label_for_transfer(): void
    {
        $order = Order::factory()->transfer()->create();

        $this->assertSame('Transfer Bank', $order->paymentMethodLabel());
        $this->assertSame('Transfer Bank', PaymentMethod::TRANSFER->label());
        $this->assertSame('Midtrans', PaymentMethod::MIDTRANS->label());
    }

    public function test_bank_accounts_are_parsed_from_settings(): void
    {
        SettingService::set('bank_accounts', json_encode([
            ['bank' => 'BCA', 'number' => '1234567890', 'holder' => 'Yuli'],
            ['bank' => 'BRI', 'number' => '0987654321', 'holder' => 'Yuli'],
            ['bank' => 'BNI', 'number' => '111'],
        ]));

        $settings = app(ManualTransferSettings::class);

        $this->assertSame([
            ['bank' => 'BCA', 'number' => '1234567890', 'holder' => 'Yuli'],
            ['bank' => 'BRI', 'number' => '0987654321', 'holder' => 'Yuli'],
        ], $settings->bankAccounts());
        $this->assertTrue($settings->hasBankAccounts());

        SettingService::set('bank_accounts', 'rusak');

        $this->assertSame([], $settings->bankAccounts());
        $this->assertFalse($settings->hasBankAccounts());
    }

    public function test_unique_code_settings_defaults(): void
    {
        $settings = app(ManualTransferSettings::class);

        $this->assertTrue($settings->uniqueCodeEnabled());
        $this->assertSame(1, $settings->uniqueCodeMin());
        $this->assertSame(999, $settings->uniqueCodeMax());

        SettingService::set('unique_code_enabled', '0');
        SettingService::set('unique_code_min', '10');
        SettingService::set('unique_code_max', '50');

        $this->assertFalse($settings->uniqueCodeEnabled());
        $this->assertSame(10, $settings->uniqueCodeMin());
        $this->assertSame(50, $settings->uniqueCodeMax());
    }

    public function test_admin_order_list_renders_awaiting_verification(): void
    {
        $admin = User::factory()->admin()->create();
        Order::factory()->awaitingVerification()->create();

        $this->actingAs($admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Verifikasi');
    }

    public function test_order_page_title_for_awaiting_verification(): void
    {
        $order = Order::factory()->awaitingVerification()->create();

        $this->get(route('checkout.success', $order))
            ->assertOk()
            ->assertSee('Menunggu Verifikasi');
    }
}
