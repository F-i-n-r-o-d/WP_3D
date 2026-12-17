<?php

return [

    'required' => 'Pole :attribute je povinné.',
    'string' => 'Pole :attribute musí být text.',
    'email' => 'Pole :attribute musí být platný e-mail.',
    'unique' => 'Tento :attribute už je použitý.',
    'confirmed' => 'Hesla se neshodují.',

    'min' => [
        'string' => 'Pole :attribute musí mít alespoň :min znaků.',
    ],

    'max' => [
        'string' => 'Pole :attribute může mít maximálně :max znaků.',
    ],

    'attributes' => [
        'name' => 'jméno',
        'email' => 'e-mail',
        'password' => 'heslo',
    ],

];
