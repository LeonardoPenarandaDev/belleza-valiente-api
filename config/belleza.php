<?php

return [

    /*
    | Porcentaje de comisión de la plataforma sobre el valor pagado.
    | Se separa del saldo de la profesional al aceptar la cita (sobre el precio
    | acordado) y se cobra al completarla (plan, sección 6).
    */
    'comision_porcentaje' => (float) env('BELLEZA_COMISION_PORCENTAJE', 15),

    /*
    | Búsqueda por cercanía: profesionales con su ubicación base a máximo
    | esta distancia (en km) del punto de la clienta.
    */
    'radio_cercania_km' => (float) env('BELLEZA_RADIO_CERCANIA_KM', 15),

    /*
    | La profesional puede avisar que va en camino desde estas horas antes
    | de la cita.
    */
    'en_camino_horas_antes' => (int) env('BELLEZA_EN_CAMINO_HORAS_ANTES', 3),

    /*
    | Pedidos abiertos (plan, sección 5): vencen estos minutos antes de la hora
    | del servicio, o estas horas después de publicados si eso es antes.
    */
    'pedido_minutos_antes' => (int) env('BELLEZA_PEDIDO_MINUTOS_ANTES', 30),
    'pedido_horas_maximas' => (int) env('BELLEZA_PEDIDO_HORAS_MAXIMAS', 24),

    /* Pedidos abiertos a la vez por clienta. */
    'pedidos_abiertos_maximos' => (int) env('BELLEZA_PEDIDOS_ABIERTOS_MAXIMOS', 2),

    /*
    | Recargas de saldo de las profesionales (plan, sección 6), en pesos.
    */
    'recarga_minima' => (int) env('BELLEZA_RECARGA_MINIMA', 10000),
    'recarga_maxima' => (int) env('BELLEZA_RECARGA_MAXIMA', 1000000),
    'montos_recarga' => [20000, 50000, 100000],

];
