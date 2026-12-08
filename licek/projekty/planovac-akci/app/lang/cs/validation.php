<?php

// Základní české hlášky validace (pro formuláře, které nemají vlastní messages()).
return [
    'confirmed' => 'Potvrzení pole :attribute se neshoduje.',
    'current_password' => 'Heslo není správné.',
    'email' => 'Pole :attribute musí být platný e-mail.',
    'lowercase' => 'Pole :attribute musí být malými písmeny.',
    'max' => ['string' => 'Pole :attribute může mít nejvýše :max znaků.', 'numeric' => 'Pole :attribute může být nejvýše :max.'],
    'min' => ['string' => 'Pole :attribute musí mít alespoň :min znaků.', 'numeric' => 'Pole :attribute musí být alespoň :min.'],
    'password' => [
        'letters' => 'Heslo musí obsahovat alespoň jedno písmeno.',
        'mixed' => 'Heslo musí obsahovat velké i malé písmeno.',
        'numbers' => 'Heslo musí obsahovat alespoň jedno číslo.',
        'symbols' => 'Heslo musí obsahovat alespoň jeden symbol.',
        'uncompromised' => 'Toto heslo se objevilo v úniku dat, zvol jiné.',
    ],
    'required' => 'Pole :attribute je povinné.',
    'string' => 'Pole :attribute musí být text.',
    'unique' => 'Tento :attribute už někdo používá.',
    'in' => 'Zvolená hodnota pole :attribute není platná.',
    'boolean' => 'Pole :attribute musí být ano/ne.',
    'integer' => 'Pole :attribute musí být celé číslo.',
    'date' => 'Pole :attribute musí být platné datum.',

    'attributes' => [
        'name' => 'jméno',
        'email' => 'e-mail',
        'password' => 'heslo',
        'current_password' => 'současné heslo',
        'role' => 'role',
    ],
];
