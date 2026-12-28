<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hasta el 27/12 el boton G de "Ingresar" creaba las cuentas nuevas de Google
 * como productor "pendiente" (esperando al Administrador), aunque la persona
 * solo queria entrar como comprador. Esto pasa a comprador aprobado SOLO esas
 * cuentas: entraron por Google (sin contraseña), siguen pendientes y su
 * registro de productor esta vacio (sin CI ni telefono, sin parcelas,
 * alertas ni certificaciones). Una solicitud de trabajo de verdad siempre
 * tiene contraseña y esos datos, asi que no se toca.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cuentas = DB::table('usuario')
            ->join('productor', 'productor.usuario_id', '=', 'usuario.id')
            ->where('usuario.rol', 'productor')
            ->where('usuario.estado', 'pendiente')
            ->whereNull('usuario.password')
            ->whereNotNull('usuario.google_id')
            ->where(fn ($q) => $q->whereNull('productor.ci')->orWhere('productor.ci', ''))
            ->where(fn ($q) => $q->whereNull('productor.telefono')->orWhere('productor.telefono', ''))
            ->whereNotExists(fn ($q) => $q->from('parcela')->whereColumn('parcela.productor_id', 'productor.id'))
            ->whereNotExists(fn ($q) => $q->from('alerta')->whereColumn('alerta.productor_id', 'productor.id'))
            ->whereNotExists(fn ($q) => $q->from('certificacion')->whereColumn('certificacion.productor_id', 'productor.id'))
            ->select('usuario.id as usuario_id', 'productor.id as productor_id')
            ->get();

        foreach ($cuentas as $cuenta) {
            DB::transaction(function () use ($cuenta) {
                DB::table('productor')->where('id', $cuenta->productor_id)->delete();

                if (! DB::table('comprador')->where('usuario_id', $cuenta->usuario_id)->exists()) {
                    DB::table('comprador')->insert([
                        'usuario_id' => $cuenta->usuario_id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                DB::table('usuario')->where('id', $cuenta->usuario_id)->update([
                    'rol' => 'comprador',
                    'estado' => 'aprobado',
                ]);
            });
        }
    }

    public function down(): void
    {
        // No se vuelve atras: eran cuentas creadas por error como productor.
    }
};
