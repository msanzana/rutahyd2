<?php
declare(strict_types=1);
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Contrato transitorio: el lector legado sólo entiende la presentación principal.
 * No depende de la guarda de edición: sigue protegiendo tras una deshabilitación.
 */
final class PresentacionPrincipalLegada
{
    public function acreditar(int $productoId,int $presentacionId): void
    {
        abort_unless(DB::transactionLevel()>0,500,'Validación de presentación fuera de transacción.');
        $producto=DB::table('productos')->where('id',$productoId)->lockForUpdate()->first(['id','activo']);
        $principal=DB::table('presentaciones_productos')->where('producto_id',$productoId)->orderBy('id')
            ->lockForUpdate()->first(['id','activo']);
        if(!$producto||!$producto->activo||!$principal||!$principal->activo||(int)$principal->id!==$presentacionId)
            throw ValidationException::withMessages(['detalles'=>'Esta operación legada solo admite la presentación principal activa. Utilice las presentaciones adicionales en Compras.']);
    }
}
