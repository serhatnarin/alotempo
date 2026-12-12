<?php

declare(strict_types=1);

/*
 * Turkish validation messages for the rules the application uses. Any rule
 * added to a form gets its Turkish message here in the same change; the
 * translation parity test fails otherwise.
 */
return [
    'confirmed' => ':attribute onayı eşleşmiyor.',
    'current_password' => 'Parola hatalı.',
    'email' => ':attribute geçerli bir e-posta adresi olmalıdır.',
    'in' => 'Seçilen :attribute geçersiz.',
    'max' => [
        'string' => ':attribute en fazla :max karakter olabilir.',
    ],
    'min' => [
        'string' => ':attribute en az :min karakter olmalıdır.',
    ],
    'password' => [
        'letters' => ':attribute en az bir harf içermelidir.',
        'mixed' => ':attribute en az bir büyük ve bir küçük harf içermelidir.',
        'numbers' => ':attribute en az bir rakam içermelidir.',
        'symbols' => ':attribute en az bir sembol içermelidir.',
        'uncompromised' => 'Bu :attribute bir veri sızıntısında görülmüş. Lütfen farklı bir :attribute seçin.',
    ],
    'regex' => ':attribute biçimi geçersiz.',
    'required' => ':attribute alanı zorunludur.',
    'string' => ':attribute metin olmalıdır.',

    'attributes' => [
        'code' => 'doğrulama kodu',
        'current_password' => 'mevcut parola',
        'email' => 'e-posta adresi',
        'name' => 'ad',
        'password' => 'parola',
        'recovery_code' => 'kurtarma kodu',
    ],
];
