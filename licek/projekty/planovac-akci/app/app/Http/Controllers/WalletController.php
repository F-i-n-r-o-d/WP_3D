<?php

namespace App\Http\Controllers;

use App\Models\Block;
use App\Services\TokenService;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    /** Peněženka: zůstatek, adresa, zamčené kauce a historie pohybů. */
    public function index(Request $request, TokenService $tokens)
    {
        $user = $request->user();

        // Účty vzniklé před zavedením tokenů dostanou peněženku při první návštěvě.
        if (! $user->wallet_address) {
            $tokens->openWallet($user);
            $user->refresh();
        }

        $blocks = Block::with(['event:id,title', 'from:id,name', 'to:id,name'])
            ->where(fn ($q) => $q->where('from_user_id', $user->id)->orWhere('to_user_id', $user->id))
            ->orderByDesc('index')
            ->paginate(12);

        $received = (int) Block::where('to_user_id', $user->id)->sum('amount');
        // Propadlá kauce je jen záznam: tokeny odešly už při zamčení, podruhé se nepočítají.
        $sent = (int) Block::where('from_user_id', $user->id)->where('type', '!=', 'deposit_forfeit')->sum('amount');

        return view('wallet.index', [
            'user' => $user,
            'blocks' => $blocks,
            'locked' => $user->lockedDeposits(),
            'received' => $received,
            'sent' => $sent,
        ]);
    }
}
