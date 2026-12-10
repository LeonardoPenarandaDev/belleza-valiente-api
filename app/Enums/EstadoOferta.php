<?php

namespace App\Enums;

enum EstadoOferta: string
{
    case Pendiente = 'pendiente';
    case Elegida = 'elegida';
    case Descartada = 'descartada';
}
