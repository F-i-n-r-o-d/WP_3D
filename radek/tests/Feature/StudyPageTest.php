<?php

namespace Tests\Feature;

use Tests\TestCase;

class StudyPageTest extends TestCase
{
    public function test_study_page_is_public_and_loads(): void
    {
        $this->get('/jak-to-funguje')->assertOk()->assertSee('Jak to funguje');
    }

    public function test_study_page_explains_the_unseen_exam_track(): void
    {
        $this->get(route('study'))->assertOk()->assertSee('Nordschleife');
    }
}
