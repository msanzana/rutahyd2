<?php
declare(strict_types=1);
namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Identidad exacta del documento interno de devolución. No es DTE. */
final class DocumentoInternoDevolucion
{
    public static function verificar(): int {
        abort_unless(DB::transactionLevel()>0,409,'Documento interno requiere transacción.');
        $id=config('devoluciones.tipo_documento_interno');
        abort_unless(is_int($id)&&$id>0,409,'Documento interno no configurado.');
        $doc=DB::table('tipo_documentos')->where('id',$id)->lockForUpdate()->first();
        abort_unless($doc&&$doc->codigo==='DEVOLUCION_INVENTARIO'&&$doc->familia==='INTERNO'
            &&$doc->codigo_sii===null&&(int)$doc->activo===1
            &&(int)$doc->documento_venta===0&&(int)$doc->documento_compra===0
            &&(int)$doc->disponible_pos===0&&(int)$doc->documento_electronico===0
            &&(int)$doc->dias_vencimiento===0,409,'Documento interno de devolución no acreditado.');
        return $id;
    }
}
