<?php

namespace App\Services;

use App\Models\Block;

/**
 * Projde celý řetězec od prvního bloku a zkontroluje, že na sebe bloky navazují
 * a že uložený hash odpovídá údajům v bloku.
 */
class ChainVerifier
{
    /**
     * @return array{valid: bool, checked: int, broken_index: ?int, reason: ?string}
     */
    public function verify(): array
    {
        $prevHash = Block::GENESIS_HASH;
        $expectedIndex = 1;
        $checked = 0;

        foreach (Block::orderBy('index')->lazy(500) as $block) {
            $reason = match (true) {
                $block->index !== $expectedIndex => 'Chybí blok nebo nesedí pořadí.',
                $block->prev_hash !== $prevHash => 'Blok nenavazuje na hash předchozího bloku.',
                $block->recomputeHash() !== $block->hash => 'Údaje v bloku byly změněny, hash nesedí.',
                default => null,
            };

            if ($reason) {
                return ['valid' => false, 'checked' => $checked, 'broken_index' => $block->index, 'reason' => $reason];
            }

            $prevHash = $block->hash;
            $expectedIndex++;
            $checked++;
        }

        return ['valid' => true, 'checked' => $checked, 'broken_index' => null, 'reason' => null];
    }
}
