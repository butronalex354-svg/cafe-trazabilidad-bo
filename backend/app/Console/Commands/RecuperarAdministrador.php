<?php

namespace App\Console\Commands;

use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Plan de emergencia si un administrador se olvida su contraseña y no hay
 * otro administrador que se la cambie desde el panel.
 *
 * Solo lo puede ejecutar quien tiene acceso al servidor (en Railway, el
 * dueño del proyecto), por eso no es un riesgo: desde internet no se llega.
 * Genera una contraseña TEMPORAL al azar: sirve para entrar una vez y el
 * sistema obliga a crear una nueva. Cierra las sesiones abiertas de esa
 * cuenta y queda anotado en la auditoria.
 */
class RecuperarAdministrador extends Command
{
    protected $signature = 'admin:recuperar {email : Correo de la cuenta de administrador}';

    protected $description = 'Da una contraseña temporal a un administrador que olvidó la suya';

    public function handle(): int
    {
        $usuario = User::where('email', $this->argument('email'))->first();

        if (! $usuario) {
            $this->error('No hay ninguna cuenta con ese correo.');

            return self::FAILURE;
        }
        if ($usuario->rol !== 'administrador') {
            $this->error('Esa cuenta no es de administrador. A los demás usuarios se les cambia la contraseña desde el panel del administrador.');

            return self::FAILURE;
        }

        // 12 caracteres con letras y numeros (la misma regla del sistema)
        do {
            $temporal = Str::password(12, letters: true, numbers: true, symbols: false, spaces: false);
        } while (! preg_match('/[A-Za-z]/', $temporal) || ! preg_match('/\d/', $temporal));

        $usuario->update(['password' => $temporal, 'debe_cambiar_password' => true]);
        $usuario->tokens()->delete();

        Auditoria::registrar(null, $usuario->id, 'recuperar_admin', "Se recuperó la cuenta de administrador de {$usuario->nombre} ({$usuario->email}) desde el servidor, con una contraseña temporal.");

        $this->info("Contraseña temporal para {$usuario->email}: {$temporal}");
        $this->line('Entra al sistema con ella: te va a pedir crear tu propia contraseña.');
        if ($usuario->estado !== 'aprobado') {
            $this->warn("Ojo: la cuenta está \"{$usuario->estado}\", no podrá entrar hasta que esté aprobada.");
        }

        return self::SUCCESS;
    }
}
