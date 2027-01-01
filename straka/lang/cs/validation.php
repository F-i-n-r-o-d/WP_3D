<?php

return [

    'required' => 'Pole :attribute je povinné.',
    'string' => 'Pole :attribute musí být text.',
    'email' => 'Pole :attribute musí být platný e-mail.',
    'unique' => 'Tento :attribute už je použitý.',
    'confirmed' => 'Hesla se neshodují.',
    'numeric' => 'Pole :attribute musí být číslo.',
    'integer' => 'Pole :attribute musí být celé číslo.',
    'date' => 'Pole :attribute musí být platné datum.',
    'exists' => 'Vybraná :attribute není platná.',

    'gt' => [
        'numeric' => 'Pole :attribute musí být větší než :value.',
    ],

    'min' => [
        'string' => 'Pole :attribute musí mít alespoň :min znaků.',
    ],

    'max' => [
        'numeric' => 'Pole :attribute může být maximálně :max.',
        'string' => 'Pole :attribute může mít maximálně :max znaků.',
    ],

    'attributes' => [
        'name' => 'jméno',
        'email' => 'e-mail',
        'password' => 'heslo',
        'amount' => 'částka',
        'date' => 'datum',
        'category_id' => 'kategorie',
        'subcategory_id' => 'podkategorie',
        'note' => 'poznámka',
    ],

];
