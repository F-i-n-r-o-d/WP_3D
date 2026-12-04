<?php

namespace App\Http\Requests;

use App\Neuro\TrackGrid;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A track from the editor (F6–F10, N9). The editor always sends the whole
 * 160 × 100 grid; the server checks it again, the browser is never trusted.
 */
class TrackRequest extends FormRequest
{
    public const WIDTH = 160;

    public const HEIGHT = 100;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'is_public' => ['boolean'],
            'cells' => ['required', 'string', 'size:'.(self::WIDTH * self::HEIGHT), 'regex:/^[.#miwbF]+$/'],
            'start_x' => ['required', 'integer', 'min:0', 'max:'.(self::WIDTH - 1)],
            'start_y' => ['required', 'integer', 'min:0', 'max:'.(self::HEIGHT - 1)],
            'start_angle' => ['required', 'numeric', 'min:-3.15', 'max:3.15'],
        ];
    }

    public function messages(): array
    {
        return [
            'cells.size' => 'Trať nemá správnou velikost.',
            'cells.regex' => 'Trať obsahuje neznámý typ políčka.',
        ];
    }

    /** When the fields are fine, check that the finish can be reached from the start (F8, F9). */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $grid = new TrackGrid(self::WIDTH, self::HEIGHT, $this->input('cells'));
                foreach ($grid->validate($this->integer('start_x'), $this->integer('start_y')) as $error) {
                    $validator->errors()->add('cells', $error);
                }
            },
        ];
    }

    /** Fields for Track::fill(). */
    public function trackData(): array
    {
        return [
            'name' => $this->validated('name'),
            'is_public' => $this->boolean('is_public'),
            'width' => self::WIDTH,
            'height' => self::HEIGHT,
            'cells' => $this->validated('cells'),
            'start_x' => $this->integer('start_x'),
            'start_y' => $this->integer('start_y'),
            'start_angle' => (float) $this->validated('start_angle'),
        ];
    }
}
