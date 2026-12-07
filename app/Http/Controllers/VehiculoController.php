<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Trabajador;
use App\Models\Vehiculo;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VehiculoController extends Controller
{
    public function index()
    {
        $vehiculos = Vehiculo::with('conductor')->orderByDesc('activo')->orderBy('tipo')->orderBy('placa')->get();
        $hoy = \App\Models\Registro::whereDate('created_at', today())->where('clave', 'like', 'preop_%')
            ->latest()->get()->keyBy('vehiculo_id');

        return view('vehiculos.index', compact('vehiculos', 'hoy'));
    }

    public function create()
    {
        return view('vehiculos.form', ['v' => new Vehiculo(['activo' => true, 'tipo' => 'moto']), 'conductores' => $this->conductores()]);
    }

    public function store(Request $request)
    {
        $v = Vehiculo::create($this->validar($request));
        Bitacora::log('vehiculo_creado', $v);

        return redirect()->route('vehiculos.index')->with('ok', "Vehículo {$v->placa} registrado.");
    }

    public function edit(Vehiculo $vehiculo)
    {
        return view('vehiculos.form', ['v' => $vehiculo, 'conductores' => $this->conductores()]);
    }

    public function update(Request $request, Vehiculo $vehiculo)
    {
        $vehiculo->update($this->validar($request, $vehiculo));
        Bitacora::log('vehiculo_actualizado', $vehiculo);

        return redirect()->route('vehiculos.index')->with('ok', 'Vehículo actualizado.');
    }

    private function conductores()
    {
        return Trabajador::where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'cedula']);
    }

    private function validar(Request $request, ?Vehiculo $v = null): array
    {
        $request->merge(['placa' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('placa')))]);

        $d = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(Vehiculo::TIPOS))],
            'placa' => ['required', 'string', 'max:10', Rule::unique('vehiculos')->where('empresa_id', Tenant::id())->ignore($v)],
            'marca' => 'nullable|string|max:60',
            'linea' => 'nullable|string|max:60',
            'modelo' => 'nullable|integer|between:1950,2100',
            'cilindraje' => 'nullable|integer|min:0|max:20000',
            'soat_vence' => 'nullable|date',
            'tecnomecanica_vence' => 'nullable|date',
            'poliza_vence' => 'nullable|date',
            'kilometraje' => 'nullable|integer|min:0',
            'conductor_id' => ['nullable', Rule::exists('trabajadores', 'id')->where('empresa_id', Tenant::id())],
        ]);
        $d['kilometraje'] = (int) ($d['kilometraje'] ?? 0);
        $d['activo'] = $request->boolean('activo');

        return $d;
    }
}
