<?php

namespace App\Services\Billing;

use App\Enums\LedgerEntryType;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class Ledger
{
    public function purchase(User $user, int $nanos, string $purchaseId): void
    {
        $this->record($user->id, null, LedgerEntryType::Purchase, $nanos, "purchase:{$purchaseId}");
    }

    public function hold(Generation $generation): void
    {
        $this->record(
            $generation->user_id,
            $generation->id,
            LedgerEntryType::Hold,
            -$generation->estimate_max_nanos,
            self::generationReference($generation, LedgerEntryType::Hold),
            requireSufficientBalance: true,
        );
    }

    public function release(Generation $generation): void
    {
        $this->record(
            $generation->user_id,
            $generation->id,
            LedgerEntryType::Release,
            $generation->estimate_max_nanos,
            self::generationReference($generation, LedgerEntryType::Release),
        );
    }

    public function charge(Generation $generation, int $nanos): void
    {
        $this->record(
            $generation->user_id,
            $generation->id,
            LedgerEntryType::Charge,
            -$nanos,
            self::generationReference($generation, LedgerEntryType::Charge),
        );
    }

    public static function generationReference(Generation $generation, LedgerEntryType $type): string
    {
        return "generation:{$generation->id}:{$type->value}";
    }

    public function lockBalance(int $userId): User
    {
        return User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
    }

    private function record(int $userId, ?string $generationId, LedgerEntryType $type, int $amount, string $reference, bool $requireSufficientBalance = false): bool
    {
        return DB::transaction(function () use ($userId, $generationId, $type, $amount, $reference, $requireSufficientBalance) {
            $user = $this->lockBalance($userId);

            if (LedgerEntry::query()->where('reference', $reference)->exists()) {
                return false;
            }

            if ($requireSufficientBalance && $user->balance_nanos + $amount < 0) {
                throw new InsufficientCredits;
            }

            LedgerEntry::query()->create([
                'user_id' => $userId,
                'generation_id' => $generationId,
                'type' => $type,
                'amount_nanos' => $amount,
                'reference' => $reference,
            ]);

            $user->increment('balance_nanos', $amount);

            return true;
        });
    }
}
