<?php

/*
|--------------------------------------------------------------------------
| Sentry (opcional)
|--------------------------------------------------------------------------
|
| Avisa de los errores de la aplicación. Está apagado mientras no exista
| SENTRY_LARAVEL_DSN: sin él no se envía nada. Lo que no aparece aquí usa los
| valores del paquete.
|
| Las facturas llevan datos de clientes, así que se envía solo lo necesario
| para encontrar el fallo: ni datos personales, ni el contenido de los
| formularios, ni los valores de las consultas.
|
*/

return [

    'dsn' => env('SENTRY_LARAVEL_DSN'),

    'environment' => env('SENTRY_ENVIRONMENT'),

    'release' => env('SENTRY_RELEASE'),

    'send_default_pii' => false,

    'max_request_body_size' => 'never',

    // Solo errores, sin medir el rendimiento.
    'traces_sample_rate' => null,

];
