<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPaymentSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function settingsPage(): Testable
    {
        SettingService::set('site_name', 'Jamu Mak Yuli');
        SettingService::set('expiry_order', '1440');

        return Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.settings');
    }

    public function test_saves_bank_accounts_as_json(): void
    {
        $this->settingsPage()
            ->set('bankAccounts', [
                ['bank' => ' BCA ', 'number' => ' 1234567890 ', 'holder' => ' Yuli '],
                ['bank' => 'BRI', 'number' => '0987 6543 21', 'holder' => 'Yuli Astuti'],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([
            ['bank' => 'BCA', 'number' => '1234567890', 'holder' => 'Yuli'],
            ['bank' => 'BRI', 'number' => '0987 6543 21', 'holder' => 'Yuli Astuti'],
        ], json_decode((string) setting('bank_accounts'), true));
    }

    public function test_loads_saved_bank_accounts(): void
    {
        $this->configureBankAccount('Mandiri', '1112223334', 'Mak Yuli');

        $this->settingsPage()
            ->assertSet('bankAccounts', [['bank' => 'Mandiri', 'number' => '1112223334', 'holder' => 'Mak Yuli']])
            ->assertSee('Rekening Tujuan');
    }

    public function test_bank_account_fields_are_required(): void
    {
        $this->settingsPage()
            ->set('bankAccounts', [['bank' => '', 'number' => '', 'holder' => '']])
            ->call('save')
            ->assertHasErrors([
                'bankAccounts.0.bank' => 'required',
                'bankAccounts.0.number' => 'required',
                'bankAccounts.0.holder' => 'required',
            ]);
    }

    public function test_limits_bank_accounts_to_five(): void
    {
        $page = $this->settingsPage()->set('bankAccounts', []);

        foreach (range(1, 6) as $ignored) {
            $page->call('addBankAccount');
        }

        $this->assertCount(5, $page->get('bankAccounts'));

        $row = ['bank' => 'BCA', 'number' => '123', 'holder' => 'Yuli'];

        $this->settingsPage()
            ->set('bankAccounts', array_fill(0, 6, $row))
            ->call('save')
            ->assertHasErrors(['bankAccounts' => 'max']);
    }

    public function test_removes_bank_account_row(): void
    {
        $this->settingsPage()
            ->set('bankAccounts', [
                ['bank' => 'BCA', 'number' => '1', 'holder' => 'A'],
                ['bank' => 'BRI', 'number' => '2', 'holder' => 'B'],
            ])
            ->call('removeBankAccount', 0)
            ->assertSet('bankAccounts', [['bank' => 'BRI', 'number' => '2', 'holder' => 'B']]);
    }

    public function test_account_number_accepts_digits_and_spaces_only(): void
    {
        $this->settingsPage()
            ->set('bankAccounts', [['bank' => 'BCA', 'number' => '12-34', 'holder' => 'Yuli']])
            ->call('save')
            ->assertHasErrors(['bankAccounts.0.number' => 'regex']);

        $this->settingsPage()
            ->set('bankAccounts', [['bank' => 'BCA', 'number' => '1234 5678', 'holder' => 'Yuli']])
            ->call('save')
            ->assertHasNoErrors();
    }

    public function test_unique_code_range_validation(): void
    {
        $this->settingsPage()->set('values.unique_code_min', '0')->call('save')
            ->assertHasErrors(['values.unique_code_min' => 'min']);

        $this->settingsPage()->set('values.unique_code_min', '50')->set('values.unique_code_max', '10')->call('save')
            ->assertHasErrors(['values.unique_code_max' => 'gte']);

        $this->settingsPage()->set('values.unique_code_max', '10000')->call('save')
            ->assertHasErrors(['values.unique_code_max' => 'max']);
    }

    public function test_unique_code_range_defaults(): void
    {
        $this->settingsPage()
            ->assertSet('values.unique_code_min', '1')
            ->assertSet('values.unique_code_max', '999')
            ->assertSet('uniqueCodeEnabled', true);
    }

    public function test_saves_unique_code_toggle_and_range(): void
    {
        $this->settingsPage()
            ->set('uniqueCodeEnabled', false)
            ->set('values.unique_code_min', '100')
            ->set('values.unique_code_max', '500')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('0', setting('unique_code_enabled'));
        $this->assertSame('100', setting('unique_code_min'));
        $this->assertSame('500', setting('unique_code_max'));
    }
}
