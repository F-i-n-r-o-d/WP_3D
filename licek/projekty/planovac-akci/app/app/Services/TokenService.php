<?php

namespace App\Services;

use App\Exceptions\InsufficientFundsException;
use App\Models\Block;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Jediné místo v aplikaci, kde vznikají bloky a mění se zůstatky SLV.
 * Vše běží v databázové transakci: buď se zapíše blok i zůstatky, nebo nic.
 */
class TokenService
{
    public const WELCOME_BONUS = 100;

    /** Založí peněženku (adresu) a připíše uvítací bonus. Volá se jednou po registraci. */
    public function openWallet(User $user): void
    {
        DB::transaction(function () use ($user) {
            if ($user->wallet_address) {
                return;
            }
            do {
                $address = 'slv_'.bin2hex(random_bytes(6));
            } while (User::where('wallet_address', $address)->exists());

            $user->forceFill(['wallet_address' => $address])->save();
            $this->record(null, $user, self::WELCOME_BONUS, 'welcome');
        });
    }

    /** Přihlášení na akci: kauce odejde z peněženky do úschovy. */
    public function lockDeposit(User $user, Event $event, int $amount): void
    {
        if ($amount > 0) {
            $this->record($user, null, $amount, 'deposit_lock', $event);
        }
    }

    /** Odhlášení nebo zrušení akce: kauce se vrátí z úschovy do peněženky. */
    public function returnDeposit(User $user, Event $event, int $amount): void
    {
        if ($amount > 0) {
            $this->record(null, $user, $amount, 'deposit_return', $event);
        }
    }

    /**
     * Kauce toho, kdo nepřišel, propadá: z úschovy přejde do společného banku akce.
     * Zůstatek uživatele se nemění (kauci už nemá od přihlášení), blok ale říká, čí kauce propadla.
     */
    public function forfeitDeposit(User $user, Event $event, int $amount): void
    {
        if ($amount > 0) {
            $this->record($user, null, $amount, 'deposit_forfeit', $event, moveBalance: false);
        }
    }

    /** Podíl z propadlých kaucí pro toho, kdo na akci přišel. */
    public function reward(User $user, Event $event, int $amount): void
    {
        if ($amount > 0) {
            $this->record(null, $user, $amount, 'reward', $event);
        }
    }

    /**
     * Zapíše jeden pohyb tokenů jako nový blok a upraví zůstatky.
     * $from = null znamená systém/úschovu (tokeny vznikají nebo se uvolňují),
     * $to = null znamená úschovu (tokeny jsou zamčené).
     */
    public function record(?User $from, ?User $to, int $amount, string $type, ?Event $event = null, bool $moveBalance = true): Block
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Částka musí být kladná.');
        }
        if (! isset(Block::TYPES[$type])) {
            throw new InvalidArgumentException("Neznámý typ transakce: {$type}");
        }

        return DB::transaction(function () use ($from, $to, $amount, $type, $event, $moveBalance) {
            // Zámek na posledním bloku: dva souběžné zápisy nedostanou stejný index.
            $last = Block::orderByDesc('index')->lockForUpdate()->first();

            if ($from && $moveBalance) {
                $sender = User::whereKey($from->id)->lockForUpdate()->first();
                if ($sender->balance < $amount) {
                    throw new InsufficientFundsException($sender->balance, $amount);
                }
                $sender->forceFill(['balance' => $sender->balance - $amount])->save();
                $from->balance = $sender->balance;
            }
            if ($to && $moveBalance) {
                $receiver = User::whereKey($to->id)->lockForUpdate()->first();
                $receiver->forceFill(['balance' => $receiver->balance + $amount])->save();
                $to->balance = $receiver->balance;
            }

            $index = $last ? $last->index + 1 : 1;
            $prevHash = $last->hash ?? Block::GENESIS_HASH;
            $createdAt = now()->format('Y-m-d H:i:s');

            return Block::create([
                'index' => $index,
                'from_user_id' => $from?->id,
                'to_user_id' => $to?->id,
                'amount' => $amount,
                'type' => $type,
                'event_id' => $event?->id,
                'prev_hash' => $prevHash,
                'hash' => Block::computeHash($index, $from?->id, $to?->id, $amount, $type, $event?->id, $createdAt, $prevHash),
                'created_at' => $createdAt,
            ]);
        });
    }
}
