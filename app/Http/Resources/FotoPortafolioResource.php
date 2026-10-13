<?php

namespace App\Http\Resources;

use App\Models\FotoPortafolio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FotoPortafolio */
class FotoPortafolioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url(),
        ];
    }
}
