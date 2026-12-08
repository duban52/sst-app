<?php

namespace App\Support;

use App\Models\Empresa;
use App\Models\Mensaje;
use App\Models\MensajeEntrega;
use App\Models\Registro;
use App\Models\User;
use Carbon\Carbon;

/** Tips de autocuidado y recordatorios de pausas: qué mensaje le toca a quién y la evidencia de entrega. */
class Mensajes
{
    /** Mensajes iniciales de cada empresa; SST los edita, agrega o desactiva. [tipo, titulo, texto, politica, momento, hora, dias, grupo] */
    public const BASE = [
        ['tip', 'Cero alcohol y sustancias psicoactivas', 'Recuerda que tenemos cero tolerancia al consumo de alcohol y sustancias psicoactivas antes y durante la conducción. Incluso en poca cantidad reducen tus reflejos y tu atención, y multiplican el riesgo de un siniestro vial.', 'Política de prevención del consumo de alcohol, tabaco y sustancias psicoactivas', 'preop'],
        ['tip', 'Respeta los límites de velocidad', 'La velocidad aumenta la gravedad de cualquier siniestro. Respeta los límites señalizados y baja la velocidad en zonas escolares, residenciales y con lluvia.', 'Política de seguridad vial', 'preop'],
        ['tip', 'El celular, guardado', 'No uses el celular mientras conduces, ni con manos libres para escribir o leer. Si debes contestar, detente en un lugar seguro.', 'Política de seguridad vial', 'preop'],
        ['tip', 'Si no es seguro, no lo hagas', 'Tienes derecho a detener una tarea si las condiciones no son seguras. Avisa a tu supervisor y reporta la condición en la app antes de continuar.', 'Política de seguridad y salud en el trabajo', 'ats'],
        ['tip', 'Tus EPP te cuidan', 'Usa todos los elementos de protección de tu tarea durante todo el trabajo y revísalos antes de usarlos. Si alguno está dañado, pide el cambio.', 'Política de seguridad y salud en el trabajo', 'ats'],
        ['tip', 'Siempre conectado', 'En alturas mantente conectado al 100 % a un punto de anclaje certificado y revisa tu arnés, eslingas y conectores antes de subir.', 'Programa de protección contra caídas (Res. 4272 de 2021)', 'alturas'],
        ['pausa', 'Pausa activa', 'Es hora de tu pausa activa: estira cuello, hombros, espalda, muñecas y piernas durante 5 a 10 minutos. Tu cuerpo te lo agradece.', 'Programa de pausas activas', null, '10:00', 'ls', 'operativos'],
        ['pausa', 'Pausa visual', 'Descansa la vista: cada 20 minutos mira algo a unos 6 metros durante 20 segundos, parpadea varias veces y ajusta el brillo de tu pantalla.', 'Programa de pausas activas', null, '15:00', 'lv', 'oficina'],
    ];

    public static function crearPara(Empresa $e): void
    {
        if (Mensaje::withoutGlobalScopes()->withTrashed()->where('empresa_id', $e->id)->exists()) {
            return;
        }
        foreach (self::BASE as $m) {
            (new Mensaje(array_combine(['tipo', 'titulo', 'texto', 'politica', 'momento', 'hora', 'dias', 'grupo'], $m + [4 => null, 5 => null, 6 => null, 7 => 'todos'])))
                ->forceFill(['empresa_id' => $e->id])->save();
        }
    }

    /** Al terminar un formato: el tip de ese momento que esta persona ha visto menos veces. */
    public static function alTerminar(Registro $r, User $u): ?MensajeEntrega
    {
        $momento = str_starts_with($r->clave, 'preop_') ? 'preop' : $r->clave;
        $m = Mensaje::where('tipo', 'tip')->where('activo', true)->whereIn('momento', [$momento, 'todos'])
            ->withCount(['entregas' => fn ($q) => $q->where('user_id', $u->id)])->orderBy('entregas_count')->orderBy('id')->first();

        return $m ? MensajeEntrega::create(['empresa_id' => $r->empresa_id, 'mensaje_id' => $m->id, 'user_id' => $u->id,
            'origen' => $r->clave, 'registro_id' => $r->id, 'entregado_at' => now()]) : null;
    }

    /** Recordatorios cuya hora es esta, para las personas de su grupo; cada persona lo recibe una vez al día. */
    public static function programados(Carbon $ahora): array
    {
        $dia = $ahora->dayOfWeekIso;
        $hoy = [];
        $m = Mensaje::withoutGlobalScopes()->whereNull('deleted_at')->where('tipo', 'pausa')->where('activo', true)->where('hora', $ahora->format('H:i'))
            ->whereHas('empresa', fn ($q) => $q->where('activo', true))->get()
            ->filter(fn ($m) => match ($m->dias) { 'lv' => $dia <= 5, 'ls' => $dia <= 6, default => true });
        foreach ($m as $msg) {
            $usuarios = User::where('empresa_id', $msg->empresa_id)->where('activo', true)
                ->when($msg->grupo === 'operativos', fn ($q) => $q->where('rol', 'operativo'))
                ->when($msg->grupo === 'oficina', fn ($q) => $q->where('rol', '!=', 'operativo'))->get();
            foreach ($usuarios as $u) {
                $ya = MensajeEntrega::withoutGlobalScopes()->where('mensaje_id', $msg->id)->where('user_id', $u->id)->where('entregado_at', '>=', $ahora->copy()->startOfDay())->exists();
                if (! $ya) {
                    $hoy[] = [MensajeEntrega::create(['empresa_id' => $msg->empresa_id, 'mensaje_id' => $msg->id, 'user_id' => $u->id, 'origen' => 'programado', 'entregado_at' => $ahora]), $u, $msg];
                }
            }
        }

        return $hoy;
    }

    /** El mensaje que la persona aún no ha confirmado, del último día. */
    public static function pendiente(User $u): ?MensajeEntrega
    {
        return MensajeEntrega::withoutGlobalScopes()->where('user_id', $u->id)->whereNull('leido_at')
            ->where('entregado_at', '>=', now()->subDay())->with('mensaje')->latest('entregado_at')->first();
    }
}
