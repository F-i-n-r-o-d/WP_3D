<?php

declare(strict_types=1);

use App\Neuro\TrackGrid;
use PHPUnit\Framework\TestCase;

final class TrackGridTest extends TestCase
{
    public function testValidatesCellsAndBounds(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TrackGrid(2, 2, '...');
    }

    public function testRejectsUnknownCell(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TrackGrid(1, 1, 'x');
    }

    public function testOutsideIsGrassAndDistancesFollowRoads(): void
    {
        $grid = new TrackGrid(5, 3, '##F..' . '#w###' . '#####');
        self::assertSame('.', $grid->cellAt(-1, 0));
        self::assertSame(2, $grid->distanceToFinish(0, 0));
        self::assertSame(0, $grid->distanceToFinish(2, 0));
        self::assertNull($grid->distanceToFinish(1, 1));
    }

    public function testWaterBlocksButBridgeConnects(): void
    {
        self::assertNull((new TrackGrid(3, 1, '#wF'))->distanceToFinish(0, 0));
        self::assertSame(2, (new TrackGrid(3, 1, '#bF'))->distanceToFinish(0, 0));
    }

    public function testValidateErrorsAndSuccess(): void
    {
        self::assertSame(['Na trati chybí cíl.'], (new TrackGrid(2, 1, '##'))->validate(0, 0));
        self::assertSame(['Start musí být na silnici.'], (new TrackGrid(2, 1, '.F'))->validate(0, 0));
        self::assertSame(['Ze startu se nedá dojet do cíle.'], (new TrackGrid(3, 1, '#wF'))->validate(0, 0));
        self::assertSame([], (new TrackGrid(2, 1, '#F'))->validate(0, 0));
    }

    public function testFromTextReadsOneRowPerLine(): void
    {
        $grid = TrackGrid::fromText("##F\n#..\n");

        self::assertSame(3, $grid->width());
        self::assertSame(2, $grid->height());
        self::assertSame('F', $grid->cellAt(2, 0));
        self::assertSame('.', $grid->cellAt(1, 1));
    }
}
