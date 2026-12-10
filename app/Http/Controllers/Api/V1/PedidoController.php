<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pedido\CrearPedidoRequest;
use App\Http\Resources\PedidoResource;
use App\Http\Resources\ReservaResource;
use App\Models\Oferta;
use App\Models\Pedido;
use App\Services\PedidoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Pedidos abiertos con tarifa propuesta (plan, sección 5). */
class PedidoController extends Controller
{
    /** Cuántos pedidos devuelve la lista. */
    public const LIMITE = 50;

    private const RELACIONES = [
        'servicio', 'zona', 'cliente',
        'ofertas.profesional.user', 'ofertas.profesional.fotos',
    ];

    public function __construct(private PedidoService $pedidos) {}

    /**
     * Clienta: sus pedidos, del más reciente al más antiguo.
     * Profesional: los vigentes que puede tomar, del más próximo al más lejano en el tiempo.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $query = match (true) {
            $user->esCliente() => Pedido::where('cliente_id', $user->id)->latest(),
            $user->esProfesional() && $user->profesional !== null => $this->pedidos
                ->paraProfesional($user->profesional)
                ->orderBy('fecha_hora'),
            default => abort(Response::HTTP_FORBIDDEN, 'Esta sección es para clientas y profesionales.'),
        };

        return PedidoResource::collection($query->with(self::RELACIONES)->limit(self::LIMITE)->get());
    }

    public function store(CrearPedidoRequest $request): JsonResponse
    {
        $pedido = $this->pedidos->publicar($request->user(), $request->validated());

        return $this->respuesta($pedido)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /** Los que no puede ver responden 404, para no revelar que existen. */
    public function show(Request $request, Pedido $pedido): PedidoResource
    {
        abort_unless($this->pedidos->puedeVer($pedido, $request->user()), Response::HTTP_NOT_FOUND);

        return $this->respuesta($pedido);
    }

    public function subirPrecio(Request $request, Pedido $pedido): PedidoResource
    {
        $datos = $request->validate([
            'precio_ofrecido' => ['required', 'integer', 'min:1', 'max:'.PedidoService::PRECIO_MAXIMO],
        ], [
            'precio_ofrecido.*' => 'Escribe el nuevo precio, en pesos y sin puntos.',
        ]);

        return $this->respuesta($this->pedidos->subirPrecio($pedido, $request->user(), (int) $datos['precio_ofrecido']));
    }

    public function cancelar(Request $request, Pedido $pedido): PedidoResource
    {
        return $this->respuesta($this->pedidos->cancelar($pedido, $request->user()));
    }

    public function ofertar(Request $request, Pedido $pedido): JsonResponse
    {
        $datos = $request->validate([
            'precio' => ['required', 'integer', 'min:1', 'max:'.PedidoService::PRECIO_MAXIMO],
        ], [
            'precio.*' => 'Escribe tu precio, en pesos y sin puntos.',
        ]);

        $this->pedidos->ofertar($pedido, $request->user(), (int) $datos['precio']);

        return $this->respuesta($pedido)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /** Devuelve la reserva creada (ya aceptada). */
    public function elegir(Request $request, Pedido $pedido, Oferta $oferta): ReservaResource
    {
        $reserva = $this->pedidos->elegir($pedido, $oferta, $request->user());

        return new ReservaResource($reserva->load(['servicio', 'zona', 'profesional.user', 'cliente', 'calificacion']));
    }

    private function respuesta(Pedido $pedido): PedidoResource
    {
        return new PedidoResource($pedido->refresh()->load(self::RELACIONES));
    }
}
