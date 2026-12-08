<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // oprávnění řeší EventPolicy v controlleru
    }

    public function rules(): array
    {
        $event = $this->route('event');
        $minCapacity = $event ? max(1, $event->participants()->count()) : 1;

        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'location' => ['required', 'string', 'max:160'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'capacity' => ['required', 'integer', "min:$minCapacity", 'max:1000'],
            'min_participants' => ['required', 'integer', 'min:1', 'lte:capacity'],
            'deadline_at' => ['required', 'date', 'after:now', 'before_or_equal:starts_at'],
            'deposit' => ['required', 'integer', 'min:0', 'max:50'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'název',
            'description' => 'popis',
            'location' => 'místo',
            'starts_at' => 'začátek',
            'ends_at' => 'konec',
            'capacity' => 'kapacita',
            'min_participants' => 'minimum lidí',
            'deadline_at' => 'uzávěrka',
            'deposit' => 'kauce',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Pole :attribute je povinné.',
            'integer' => 'Pole :attribute musí být celé číslo.',
            'date' => 'Pole :attribute musí být platné datum.',
            'max.string' => 'Pole :attribute může mít nejvýše :max znaků.',
            'starts_at.after' => 'Akce musí začínat v budoucnosti.',
            'ends_at.after' => 'Konec musí být po začátku.',
            'deadline_at.after' => 'Uzávěrka musí být v budoucnosti.',
            'deadline_at.before_or_equal' => 'Uzávěrka musí být nejpozději v čase začátku akce.',
            'capacity.min' => 'Kapacita musí být alespoň :min (nelze ji snížit pod počet přihlášených).',
            'capacity.max' => 'Kapacita může být nejvýše :max.',
            'min_participants.min' => 'Minimum lidí musí být alespoň :min.',
            'min_participants.lte' => 'Minimum lidí nemůže být větší než kapacita.',
            'deposit.min' => 'Kauce musí být 0–50 SLV.',
            'deposit.max' => 'Kauce musí být 0–50 SLV.',
        ];
    }
}
