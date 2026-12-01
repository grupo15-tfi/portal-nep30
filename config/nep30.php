<?php

/*
 * Configuración propia del Portal N.E.P. 30.
 */
return [
    // Administrador inicial que crea "php artisan db:seed" (AdministradorSeeder).
    // En la PC, si quedan vacíos, se usa admin@nep30.test / password.
    'admin' => [
        'dni' => env('ADMIN_DNI'),
        'apellido' => env('ADMIN_APELLIDO'),
        'nombre' => env('ADMIN_NOMBRE'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    // #162: un alumno con inscripción activa figura en «abandono» cuando acumula esta cantidad de
    // clases dictadas seguidas de su curso con «ausente» (las justificadas no cuentan y cortan la racha).
    'abandono_clases' => (int) env('NEP30_ABANDONO_CLASES', 5),
];
