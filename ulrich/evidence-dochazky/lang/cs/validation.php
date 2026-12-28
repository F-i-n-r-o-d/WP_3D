<?php

// Czech validation messages for the rules used in this app.
// Any rule missing here falls back to the English message.
return [
    'boolean' => 'Pole :attribute musí být ano nebo ne.',
    'confirmed' => 'Pole :attribute se neshoduje s potvrzením.',
    'current_password' => 'Zadané heslo není správné.',
    'date' => 'Pole :attribute musí být platné datum.',
    'date_format' => 'Pole :attribute nemá správný formát.',
    'after' => 'Pole :attribute musí být datum po :date.',
    'after_or_equal' => 'Pole :attribute musí být datum :date nebo pozdější.',
    'before_or_equal' => 'Pole :attribute musí být datum :date nebo dřívější.',
    'digits' => 'Počet číslic v poli :attribute musí být přesně :digits.',
    'email' => 'Pole :attribute musí být platná e-mailová adresa.',
    'exists' => 'Zvolená hodnota pole :attribute neexistuje.',
    'integer' => 'Pole :attribute musí být celé číslo.',
    'lowercase' => 'Pole :attribute musí být malými písmeny.',
    'max' => [
        'numeric' => 'Pole :attribute nesmí být větší než :max.',
        'string' => 'Pole :attribute může mít nejvýše :max znaků.',
    ],
    'min' => [
        'numeric' => 'Pole :attribute musí být alespoň :min.',
        'string' => 'Pole :attribute musí mít alespoň :min znaků.',
    ],
    'password' => [
        'letters' => 'Heslo musí obsahovat alespoň jedno písmeno.',
        'mixed' => 'Heslo musí obsahovat malé i velké písmeno.',
        'numbers' => 'Heslo musí obsahovat alespoň jednu číslici.',
        'symbols' => 'Heslo musí obsahovat alespoň jeden symbol.',
        'uncompromised' => 'Toto heslo se objevilo v úniku dat, zvolte jiné.',
    ],
    'required' => 'Pole :attribute je povinné.',
    'string' => 'Pole :attribute musí být text.',
    'unique' => 'Hodnota pole :attribute je už použitá.',

    // Human-readable field names used in the messages above.
    'attributes' => [
        'name' => 'jméno',
        'email' => 'e-mail',
        'password' => 'heslo',
        'current_password' => 'současné heslo',
        'first_name' => 'jméno',
        'last_name' => 'příjmení',
        'pin' => 'PIN',
        'active' => 'aktivní',
        'check_in' => 'příchod',
        'check_out' => 'odchod',
        'employee_id' => 'zaměstnanec',
        'from' => 'od',
        'to' => 'do',
        'month' => 'měsíc',
    ],
];
