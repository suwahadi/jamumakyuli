<?php

declare(strict_types=1);

namespace App\Services\Payments;

final class ManualTransferSettings
{
    public function bankAccounts(): array
    {
        $decoded = json_decode((string) setting('bank_accounts', '[]'), true);

        if (! is_array($decoded)) {
            return [];
        }

        $accounts = [];

        foreach ($decoded as $row) {
            if (! is_array($row)) {
                continue;
            }

            $account = [
                'bank' => trim((string) ($row['bank'] ?? '')),
                'number' => trim((string) ($row['number'] ?? '')),
                'holder' => trim((string) ($row['holder'] ?? '')),
            ];

            if (in_array('', $account, true)) {
                continue;
            }

            $accounts[] = $account;
        }

        return $accounts;
    }

    public function hasBankAccounts(): bool
    {
        return $this->bankAccounts() !== [];
    }

    public function uniqueCodeEnabled(): bool
    {
        return (string) setting('unique_code_enabled', '1') === '1';
    }

    public function uniqueCodeMin(): int
    {
        return max(1, (int) setting('unique_code_min', 1));
    }

    public function uniqueCodeMax(): int
    {
        return max($this->uniqueCodeMin(), (int) setting('unique_code_max', 999));
    }
}
