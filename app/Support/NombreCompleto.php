<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * El alumno se escribe en un solo campo ("nombre_completo") y se guarda partido en nombres y apellidos.
 * Casi todo el sistema muestra los dos unidos, así que la partición solo se nota al ordenar.
 */
class NombreCompleto
{
    // Segundos nombres frecuentes: "Ana María Herrera" es nombre compuesto, "Manuela Giraldo Mejía" no.
    private const SEGUNDOS_NOMBRES = [
        'maria', 'jose', 'pablo', 'david', 'camilo', 'andres', 'carlos', 'felipe', 'esteban', 'fernando', 'alejandro',
        'alejandra', 'sebastian', 'manuel', 'antonio', 'eduardo', 'alberto', 'enrique', 'mario', 'dario', 'fernanda',
        'cristina', 'carolina', 'marcela', 'patricia', 'isabel', 'sofia', 'camila', 'andrea', 'paola', 'milena',
        'valentina', 'daniel', 'diego', 'angel', 'mauricio', 'ignacio', 'elena', 'lucia', 'del', 'de', 'stiven',
        'steven', 'alexander', 'alexandra', 'yaneth', 'janeth', 'natalia', 'tatiana', 'johana', 'yuliana', 'liliana',
    ];

    /**
     * "Ana" → [Ana, ""]; "Ana Herrera" → [Ana, Herrera]; "Ana María Herrera" → [Ana María, Herrera];
     * "Manuela Giraldo Mejía" → [Manuela, Giraldo Mejía]; con 4 o más palabras, las dos primeras son el nombre.
     */
    public static function partir(?string $nombre): array
    {
        $limpio = trim(preg_replace('/\s+/u', ' ', (string) $nombre));
        if ($limpio === '') {
            return ['', ''];
        }
        $palabras = explode(' ', $limpio);
        $cuantos = match (true) {
            count($palabras) <= 2 => 1,
            count($palabras) === 3 => in_array(self::normalizar($palabras[1]), self::SEGUNDOS_NOMBRES, true) ? 2 : 1,
            default => 2,
        };
        return [implode(' ', array_slice($palabras, 0, $cuantos)), implode(' ', array_slice($palabras, $cuantos))];
    }

    /**
     * Si los datos traen "nombre_completo", lo reemplaza por nombres y apellidos.
     * Un nombre vacío queda en null para que la regla "required" de nombres lo rechace.
     */
    public static function aplicar(array $datos): array
    {
        if (!array_key_exists('nombre_completo', $datos)) {
            // Apellidos ya no es obligatorio, pero la columna no admite null.
            if (array_key_exists('apellidos', $datos) && $datos['apellidos'] === null) {
                $datos['apellidos'] = '';
            }
            return $datos;
        }
        [$nombres, $apellidos] = self::partir($datos['nombre_completo']);
        unset($datos['nombre_completo']);
        $datos['nombres'] = $nombres === '' ? null : $nombres;
        $datos['apellidos'] = $apellidos;
        return $datos;
    }

    private static function normalizar(string $texto): string
    {
        return Str::lower(Str::ascii($texto));
    }
}
