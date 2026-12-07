<?php

return [
    'array' => 'El campo :attribute no es válido.',
    'between' => ['numeric' => ':attribute debe estar entre :min y :max.'],
    'boolean' => 'El campo :attribute no es válido.',
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'current_password' => 'La contraseña actual es incorrecta.',
    'date' => ':attribute no es una fecha válida.',
    'date_format' => ':attribute no tiene el formato :format.',
    'email' => ':attribute debe ser un correo válido.',
    'exists' => 'El valor elegido en :attribute no existe.',
    'in' => 'El valor elegido en :attribute no es válido.',
    'integer' => ':attribute debe ser un número entero.',
    'json' => ':attribute no es válido.',
    'max' => ['numeric' => ':attribute no puede ser mayor a :max.', 'string' => ':attribute no puede tener más de :max caracteres.', 'array' => ':attribute no puede tener más de :max elementos.'],
    'min' => ['numeric' => ':attribute debe ser al menos :min.', 'string' => ':attribute debe tener al menos :min caracteres.'],
    'numeric' => ':attribute debe ser un número.',
    'required' => 'Falta responder: :attribute.',
    'starts_with' => 'Falta la firma.',
    'string' => ':attribute no es válido.',
    'unique' => 'Ya existe un registro con ese :attribute.',
    'password' => [
        'letters' => 'La contraseña debe tener al menos una letra.',
        'mixed' => 'La contraseña debe tener mayúsculas y minúsculas.',
        'numbers' => 'La contraseña debe tener al menos un número.',
        'symbols' => 'La contraseña debe tener al menos un símbolo.',
        'uncompromised' => 'Esa contraseña apareció en una filtración de datos. Elige otra.',
    ],
    'attributes' => [
        'email' => 'correo', 'password' => 'contraseña', 'nombre' => 'nombre', 'cedula' => 'cédula', 'placa' => 'placa',
        'kilometraje' => 'kilometraje', 'firma' => 'firma', 'nit' => 'NIT', 'motivo_rechazo' => 'motivo',
    ],
];
