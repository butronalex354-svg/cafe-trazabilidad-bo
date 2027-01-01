<?php

namespace Tests\Feature\Seguridad;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\Apoyo\MundoCafe;
use Tests\TestCase;

/**
 * Todo lugar donde se sube un archivo recibe archivos disfrazados. Lo que no
 * es lo que dice ser no entra, y lo que entra se guarda con un nombre al azar
 * y la terminacion de su contenido verdadero.
 */
class ArchivosFalsosTest extends TestCase
{
    use MundoCafe, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->armarMundo();
    }

    /** @return array<string, array{0: string, 1: array}> formulario => [campo del archivo, ejemplo] */
    private function subidas(): array
    {
        $con = [];
        foreach ($this->formularios() as $nombre => $f) {
            foreach ($f[3] as $campo => $valor) {
                if ($valor instanceof UploadedFile) {
                    $con[$nombre] = [$campo, $f];
                }
            }
        }

        return $con;
    }

    private function archivo(string $nombre, string $contenido): UploadedFile
    {
        // No se usa UploadedFile::fake(): ese dice su tipo por el nombre, y aqui
        // justamente se prueba que el sistema mire el contenido.
        $ruta = tempnam(sys_get_temp_dir(), 'cafe');
        file_put_contents($ruta, $contenido);
        $this->beforeApplicationDestroyed(fn () => @unlink($ruta));

        return new UploadedFile($ruta, $nombre, null, null, true);
    }

    public function test_los_archivos_disfrazados_no_entran_por_ningun_lado(): void
    {
        // (inofensivo a proposito: con uno de verdad, el antivirus de Windows borra la prueba)
        $php = '<?php echo "hola"; ?>';
        $falsos = [
            'programa' => ['virus.php', $php],
            'programa con nombre de foto' => ['foto.jpg', $php],
            'programa con doble nombre' => ['foto.jpg.php', $php],
            'pagina con nombre de foto' => ['foto.png', '<html><script>alert(1)</script></html>'],
            'dibujo svg con codigo' => ['foto.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'svg con nombre de foto' => ['foto.jpg', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'],
            'programa de windows' => ['papel.pdf', "MZ\x90\x00" . str_repeat("\x00", 200)],
            'vacio' => ['foto.jpg', ''],
        ];
        $subidas = $this->subidas();
        $this->assertCount(7, $subidas);
        $antes = Storage::disk('public')->allFiles();

        foreach ($subidas as $formulario => [$campo, [$quien, $metodo, $ruta, $datos]]) {
            foreach ($falsos as $que => [$nombre, $contenido]) {
                $r = $this->pedir($quien, $metodo, $ruta, [$campo => $this->archivo($nombre, $contenido)] + $datos);
                $this->assertSame(422, $r->getStatusCode(), "{$formulario} acepto un archivo falso: {$que}");
            }
            // Muy pesado (mas de 5 MB)
            $pesado = UploadedFile::fake()->create(str_contains($formulario, 'certificacion') || str_contains($formulario, 'documento') ? 'grande.pdf' : 'grande.jpg', 6000);
            $this->assertSame(422, $this->pedir($quien, $metodo, $ruta, [$campo => $pesado] + $datos)->getStatusCode(), "{$formulario} acepto un archivo de 6 MB");
        }
        $this->assertSame($antes, Storage::disk('public')->allFiles());
    }

    public function test_una_foto_bomba_que_se_abre_enorme_no_entra(): void
    {
        // Un PNG de pocos bytes que dice medir 30000 x 30000
        $ihdr = pack('N', 30000) . pack('N', 30000) . "\x08\x02\x00\x00\x00";
        $png = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr)) . pack('N', 0) . 'IEND' . pack('N', crc32('IEND'));
        foreach ($this->subidas() as $formulario => [$campo, [$quien, $metodo, $ruta, $datos]]) {
            if (str_contains($formulario, 'certificacion') || str_contains($formulario, 'documento')) {
                continue; // un papel se guarda y se baja tal cual: el sistema no lo abre
            }
            $this->assertSame(422, $this->pedir($quien, $metodo, $ruta, [$campo => $this->archivo('bomba.png', $png)] + $datos)->getStatusCode(), $formulario);
        }
    }

    public function test_lo_que_entra_se_guarda_con_nombre_al_azar_y_su_terminacion_verdadera(): void
    {
        $foto = $this->fotoDePrueba('x.png');
        $contenido = file_get_contents($foto->getRealPath()) . '<?php echo 1; ?>';
        foreach (['../../../public/index.php', 'foto.php', 'foto.PHP.png', '..\\..\\x.html', "a\r\nSet-Cookie: x=1.png", str_repeat('largo', 60) . '.png', '😀 foto ñandú.png'] as $nombre) {
            $antes = Storage::disk('public')->allFiles();
            $r = $this->pedir('ana', 'POST', '/observaciones', ['parcela_id' => $this->m['parcela']->id, 'fecha' => now()->subDay()->toDateString(), 'nota' => 'Con foto', 'foto' => $this->archivo($nombre, $contenido)]);
            foreach (array_diff(Storage::disk('public')->allFiles(), $antes) as $guardado) {
                $this->assertMatchesRegularExpression('#^observaciones/[A-Za-z0-9]{40}\.png$#', $guardado);
            }
            $this->assertContains($r->getStatusCode(), [201, 422], $nombre);
        }
    }

    public function test_el_nombre_raro_de_un_documento_no_rompe_la_descarga(): void
    {
        foreach (["papel \"con\" comillas.pdf", "a/b\\c.pdf", "ñandú 😀.pdf", "x\r\nX-Malo: 1.pdf", str_repeat('n', 250) . '.pdf', '%2e%2e%2f.pdf'] as $nombre) {
            $r = $this->pedir('admin', 'POST', "/administrador/lotes/{$this->m['lote_exportado']->id}/documentos", ['tipo' => 'otro', 'nombre' => 'Papel', 'entidad' => 'X', 'publico' => true, 'archivo' => $this->pdf($nombre)]);
            $this->assertContains($r->getStatusCode(), [201, 422], $nombre);
            if ($r->getStatusCode() === 201) {
                $id = $r->json('documento.id') ?? $r->json('id');
                $baja = $this->pedir('admin', 'GET', "/administrador/documentos/{$id}/archivo");
                $this->assertSame(200, $baja->getStatusCode(), $nombre);
                $this->assertStringStartsWith('attachment', (string) $baja->headers->get('Content-Disposition'));
                $this->assertNull($baja->headers->get('X-Malo'));
            }
        }
    }

    public function test_los_documentos_privados_no_estan_en_ninguna_carpeta_publicada(): void
    {
        $publicadas = array_map(fn ($r) => str_replace('\\', '/', $r), array_values(config('filesystems.links')));
        $raiz = str_replace('\\', '/', storage_path('app/public'));
        $this->assertSame(["{$raiz}/diagnosticos", "{$raiz}/observaciones"], $publicadas);

        // Donde guarda cada formulario: lo privado nunca cae en esas dos carpetas
        foreach ($this->subidas() as $formulario => [, [$quien, $metodo, $ruta, $datos]]) {
            $antes = Storage::disk('public')->allFiles();
            $this->pedir($quien, $metodo, $ruta, $datos);
            $nuevos = array_values(array_diff(Storage::disk('public')->allFiles(), $antes));
            $this->assertCount(1, $nuevos, $formulario);
            $esDelProductor = in_array($formulario, ['diagnostico', 'crear observacion'], true);
            $this->assertSame($esDelProductor, (bool) preg_match('#^(diagnosticos|observaciones)/#', $nuevos[0]), "{$formulario}: {$nuevos[0]}");
        }
    }
}
