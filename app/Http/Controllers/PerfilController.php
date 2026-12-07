<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

class PerfilController extends Controller
{
    public function show(Request $request)
    {
        return view('perfil', ['user' => $request->user(), 'yo' => $request->user()->trabajador]);
    }

    /** Firma registrada: se dibuja una vez y luego se usa con un toque. */
    public function firma(Request $request)
    {
        $yo = $request->user()->trabajador;
        abort_unless($yo, 403, 'Tu usuario no está vinculado a un trabajador.');
        $request->validate(['firma' => 'required|string|starts_with:data:image/png;base64,|max:400000']);
        $png = base64_decode(substr($request->input('firma'), 22), true);
        abort_if($png === false || ! str_starts_with($png, "\x89PNG"), 422, 'La firma no es una imagen válida.');

        $ruta = "firmas/{$yo->empresa_id}/registradas/{$yo->id}.png";
        Storage::put($ruta, $png);
        $yo->forceFill(['firma_path' => $ruta])->save();
        Bitacora::log('firma_registrada', $yo);

        return back()->with('ok', 'Firma registrada. Ya puedes firmar con un toque.');
    }

    public function verFirma(Request $request)
    {
        $yo = $request->user()->trabajador;
        abort_unless($yo?->firma_path && Storage::exists($yo->firma_path), 404);

        return response(Storage::get($yo->firma_path), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }

    public function dosFactores(Request $request)
    {
        $request->validate(['actual' => 'required|current_password']);
        $activo = ! $request->user()->dos_factores;
        $request->user()->forceFill(['dos_factores' => $activo])->save();
        Bitacora::log($activo ? '2fa_activado' : '2fa_desactivado');

        return back()->with('ok', $activo ? 'Verificación en dos pasos activada: al ingresar te pediremos un código enviado a tu correo.' : 'Verificación en dos pasos desactivada.');
    }

    public function clave(Request $request)
    {
        $request->validate([
            'actual' => 'required|current_password',
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $request->user()->update(['password' => $request->input('password')]);
        Bitacora::log('clave_cambiada');

        return back()->with('ok', 'Contraseña actualizada.');
    }
}
