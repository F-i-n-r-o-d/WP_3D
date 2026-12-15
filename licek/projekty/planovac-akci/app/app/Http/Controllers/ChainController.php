<?php

namespace App\Http\Controllers;

use App\Models\Block;
use App\Services\ChainVerifier;

class ChainController extends Controller
{
    /** Veřejný průzkumník řetězce: seznam bloků od nejnovějšího. */
    public function index()
    {
        return view('chain.index', [
            'blocks' => Block::with(['event:id,title', 'from:id,name,wallet_address', 'to:id,name,wallet_address'])
                ->orderByDesc('index')
                ->paginate(15),
            'total' => Block::count(),
            'volume' => (int) Block::sum('amount'),
            'result' => session('chain_result'),
        ]);
    }

    /** Přepočítá hashe všech bloků a vrátí výsledek. */
    public function verify(ChainVerifier $verifier)
    {
        $result = $verifier->verify();

        // Při chybě rovnou skočí na stránku, kde poškozený blok je.
        $page = 1;
        if (! $result['valid']) {
            $newer = Block::where('index', '>', $result['broken_index'])->count();
            $page = intdiv($newer, 15) + 1;
        }

        return redirect()->route('chain.index', $page > 1 ? ['page' => $page] : [])->with('chain_result', $result);
    }
}
