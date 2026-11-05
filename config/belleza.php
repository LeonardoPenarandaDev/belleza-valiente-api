<?php

return [

    /*
    | Porcentaje de comisión de la plataforma sobre el valor pagado.
    | En el MVP solo se registra para reportes (el pago se hace por fuera de la app).
    | Valor por confirmar con el modelo financiero.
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

];
