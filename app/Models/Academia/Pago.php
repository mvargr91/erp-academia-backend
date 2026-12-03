<?php

namespace App\Models\Academia;

use Exception;
use Carbon\Carbon;
use App\Enum\AccionAuditoriaEnum;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Model;
use App\Models\Seguridad\AuditoriaTabla;
use App\Services\Academia\NotificadorAcademia;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Pago extends Model
{
    use HasFactory;

    protected $table = 'pagos';

    protected $fillable = [
        'alumno_id',
        'sede_id',
        'curso_id',
        'plan_id',
        'paquete_id',
        'clase_privada_id',
        'pagador_nombre',
        'monto',
        'fecha_pago',
        'metodo_pago',
        'referencia',
        'observacion',
        'usuario_creacion_id',
        'usuario_creacion_nombre',
        'usuario_modificacion_id',
        'usuario_modificacion_nombre',
    ];

    /** Tipo de pago según a qué se abona: curso, paquete de clases o clase personalizada. */
    public const CONCEPTOS = ['curso' => 'pagos.curso_id IS NOT NULL', 'paquete' => 'pagos.paquete_id IS NOT NULL',
        'clase' => 'pagos.clase_privada_id IS NOT NULL'];

    public static function obtenerColeccion($dto)
    {
        // leftJoin: el pago de una clase suelta no tiene alumno (lo tomó una persona no registrada).
        $query = DB::table('pagos')
            ->leftJoin('alumnos', 'alumnos.id', '=', 'pagos.alumno_id')
            ->leftJoin('cursos', 'cursos.id', '=', 'pagos.curso_id')
            ->leftJoin('ritmos', 'ritmos.id', '=', 'cursos.ritmo_id')
            ->leftJoin('planes', 'planes.id', '=', 'pagos.plan_id')
            ->leftJoin('sedes', 'sedes.id', '=', 'pagos.sede_id')
            ->leftJoin('paquetes_alumno as pa', 'pa.id', '=', 'pagos.paquete_id')
            ->leftJoin('planes as plan_paquete', 'plan_paquete.id', '=', 'pa.plan_id')
            ->leftJoin('clases_privadas as cp', 'cp.id', '=', 'pagos.clase_privada_id')
            ->select(
                'pagos.id',
                'pagos.sede_id',
                'sedes.nombre as sede_nombre',
                'pagos.alumno_id',
                DB::raw("COALESCE(CONCAT(alumnos.nombres,' ',alumnos.apellidos), CONCAT(pagos.pagador_nombre,' (no registrado)')) as alumno_nombre"),
                'pagos.curso_id',
                'pagos.clase_privada_id',
                DB::raw("COALESCE(ritmos.nombre, IF(pagos.clase_privada_id IS NULL, NULL, 'Clase personalizada')) as curso_nombre"),
                DB::raw("CASE WHEN pagos.curso_id IS NOT NULL THEN CONCAT(COALESCE(ritmos.nombre, 'Curso'), ' · ',"
                    . " ELT(cursos.dia + 1,'Dom','Lun','Mar','Mié','Jue','Vie','Sáb'), ' ', DATE_FORMAT(cursos.hora,'%H:%i'))"
                    . " WHEN pagos.paquete_id IS NOT NULL THEN CONCAT('Paquete: ', COALESCE(plan_paquete.nombre, CONCAT(pa.clases_total, ' clases')))"
                    . " WHEN pagos.clase_privada_id IS NOT NULL THEN IF(cp.externo_nombre IS NOT NULL, 'Clase suelta', 'Clase personalizada')"
                    . " ELSE 'Otro' END as concepto"),
                DB::raw("CASE WHEN pagos.curso_id IS NOT NULL THEN 'curso' WHEN pagos.paquete_id IS NOT NULL THEN 'paquete'"
                    . " WHEN pagos.clase_privada_id IS NOT NULL THEN 'clase' ELSE 'otro' END as tipo_concepto"),
                'pagos.plan_id',
                'planes.nombre as plan_nombre',
                'pagos.monto',
                'pagos.fecha_pago',
                'pagos.metodo_pago',
                'pagos.referencia',
                'pagos.observacion',
                'pagos.usuario_creacion_id',
                'pagos.usuario_creacion_nombre',
                'pagos.usuario_modificacion_id',
                'pagos.usuario_modificacion_nombre',
                'pagos.created_at as fecha_creacion',
                'pagos.updated_at as fecha_modificacion',
            );

        Sede::filtrar($query, 'pagos.sede_id');

        // Por nombre completo: cada palabra debe estar en el nombre del alumno (o del pagador no registrado),
        // en cualquier orden ("Laura Ríos" encuentra a "Laura Ximena Ríos").
        if (isset($dto['nombre'])) {
            foreach (preg_split('/\s+/', trim($dto['nombre']), -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
                $query->where(function ($q) use ($palabra) {
                    $q->where(DB::raw("CONCAT(COALESCE(alumnos.nombres,''),' ',COALESCE(alumnos.apellidos,''))"), 'like', "%{$palabra}%")
                        ->orWhere('pagos.pagador_nombre', 'like', "%{$palabra}%");
                });
            }
        }
        if (isset($dto['alumno_id'])) {
            $query->where('pagos.alumno_id', $dto['alumno_id']);
        }
        if (isset($dto['curso_id'])) {
            $query->where('pagos.curso_id', $dto['curso_id']);
        }
        if (isset(self::CONCEPTOS[$dto['concepto'] ?? ''])) {
            $query->whereRaw(self::CONCEPTOS[$dto['concepto']]);
        }
        if (isset($dto['fecha_desde'])) {
            $query->where('pagos.fecha_pago', '>=', $dto['fecha_desde']);
        }
        if (isset($dto['fecha_hasta'])) {
            $query->where('pagos.fecha_pago', '<=', $dto['fecha_hasta']);
        }

        if (isset($dto['ordenar_por']) && count($dto['ordenar_por']) > 0) {
            foreach ($dto['ordenar_por'] as $attribute => $value) {
                if ($attribute == 'alumno_nombre') {
                    $query->orderBy('alumnos.nombres', $value);
                }
                if ($attribute == 'sede_nombre') {
                    $query->orderBy('sedes.nombre', $value);
                }
                if ($attribute == 'curso_nombre') {
                    $query->orderBy('ritmos.nombre', $value);
                }
                if (in_array($attribute, ['monto', 'fecha_pago', 'metodo_pago', 'usuario_creacion_nombre'])) {
                    $query->orderBy('pagos.' . $attribute, $value);
                }
                if ($attribute == 'fecha_creacion') {
                    $query->orderBy('pagos.created_at', $value);
                }
                if ($attribute == 'fecha_modificacion') {
                    $query->orderBy('pagos.updated_at', $value);
                }
            }
        } else {
            $query->orderBy('pagos.fecha_pago', 'desc');
        }

        $pagos = $query->paginate($dto['limite'] ?? 100);

        return [
            'datos' => $pagos->items(),
            'desde' => $pagos->firstItem(),
            'hasta' => $pagos->lastItem(),
            'por_pagina' => $pagos->perPage(),
            'pagina_actual' => $pagos->currentPage(),
            'ultima_pagina' => $pagos->lastPage(),
            'total' => $pagos->total(),
        ];
    }

    public static function cargar($id)
    {
        $pago = Pago::find($id);

        return [
            'id' => $pago->id,
            'alumno_id' => $pago->alumno_id,
            'sede_id' => $pago->sede_id,
            'curso_id' => $pago->curso_id,
            'plan_id' => $pago->plan_id,
            'paquete_id' => $pago->paquete_id,
            'clase_privada_id' => $pago->clase_privada_id,
            'pagador_nombre' => $pago->pagador_nombre,
            'monto' => $pago->monto,
            'fecha_pago' => $pago->fecha_pago,
            'metodo_pago' => $pago->metodo_pago,
            'referencia' => $pago->referencia,
            'observacion' => $pago->observacion,
            'usuario_creacion_id' => $pago->usuario_creacion_id,
            'usuario_creacion_nombre' => $pago->usuario_creacion_nombre,
            'usuario_modificacion_id' => $pago->usuario_modificacion_id,
            'usuario_modificacion_nombre' => $pago->usuario_modificacion_nombre,
            'fecha_creacion' => (new Carbon($pago->created_at))->format('Y-m-d H:i:s'),
            'fecha_modificacion' => (new Carbon($pago->updated_at))->format('Y-m-d H:i:s'),
        ];
    }

    /** $notificar = false cuando quien llama envía su propio correo (matrícula rápida). */
    public static function modificarOCrear($dto, bool $notificar = true)
    {
        $user = Auth::user();
        $usuario = $user->usuario();

        if (!isset($dto['id'])) {
            $dto['usuario_creacion_id'] = $usuario->id ?? null;
            $dto['usuario_creacion_nombre'] = $usuario->nombre ?? null;
        }
        $dto['usuario_modificacion_id'] = $usuario->id ?? null;
        $dto['usuario_modificacion_nombre'] = $usuario->nombre ?? null;

        $pago = isset($dto['id']) ? Pago::find($dto['id']) : new Pago();
        $original = $pago->toJson();

        // Al modificar, primero revierte el efecto del monto anterior sobre el saldo.
        if (isset($dto['id'])) {
            Pago::ajustarSaldo($pago->curso_id, $pago->alumno_id, (float) $pago->monto, null, $pago->paquete_id);
        }

        $pago->fill($dto);
        // Sede donde se recibió el pago: la indicada o, si no viene, la del curso o la del selector.
        if (!$pago->sede_id) {
            $pago->sede_id = ($pago->curso_id ? DB::table('cursos')->where('id', $pago->curso_id)->value('sede_id') : null)
                ?? Sede::porDefecto();
        }
        if (!$pago->save()) {
            throw new Exception('Ocurrió un error al intentar guardar el pago.');
        }

        // Descuenta el nuevo monto del saldo de la matrícula y marca la fecha de pago.
        Pago::ajustarSaldo($pago->curso_id, $pago->alumno_id, -1 * (float) $pago->monto, $pago->fecha_pago, $pago->paquete_id);

        // Confirmación al alumno solo para pagos nuevos.
        if (!isset($dto['id']) && $notificar) {
            NotificadorAcademia::confirmacionPago($pago->id);
        }

        AuditoriaTabla::crear([
            'id_recurso' => $pago->id,
            'nombre_recurso' => Pago::class,
            'descripcion_recurso' => 'Pago #' . $pago->id,
            'accion' => isset($dto['id']) ? AccionAuditoriaEnum::MODIFICAR : AccionAuditoriaEnum::CREAR,
            'recurso_original' => isset($dto['id']) ? $original : $pago->toJson(),
            'recurso_resultante' => isset($dto['id']) ? $pago->toJson() : null,
        ]);

        return Pago::cargar($pago->id);
    }

    /**
     * Suma $delta al saldo de la matrícula del alumno en el curso.
     * $delta negativo = pago (baja el saldo); positivo = reverso.
     */
    private static function ajustarSaldo($cursoId, $alumnoId, $delta, $fechaPago = null, $paqueteId = null)
    {
        // Pago de un paquete de clases: abona al saldo del paquete.
        if ($paqueteId) {
            DB::table('paquetes_alumno')->where('id', $paqueteId)->update([
                'saldo' => DB::raw('saldo + ' . (float) $delta),
                'updated_at' => Carbon::now(),
            ]);
            return;
        }
        if (!$cursoId || !$alumnoId) {
            return;
        }
        $matricula = DB::table('curso_alumno')
            ->where('curso_id', $cursoId)
            ->where('alumno_id', $alumnoId)
            ->first();
        if (!$matricula) {
            return;
        }
        $datos = ['saldo' => (float) $matricula->saldo + $delta, 'updated_at' => Carbon::now()];
        if ($fechaPago) {
            $datos['ultima_fecha_pago'] = $fechaPago;
        }
        DB::table('curso_alumno')
            ->where('id', $matricula->id)
            ->update($datos);
    }

    public static function eliminar($id)
    {
        $pago = Pago::find($id);

        // Revierte el saldo (devuelve el monto pagado).
        Pago::ajustarSaldo($pago->curso_id, $pago->alumno_id, (float) $pago->monto, null, $pago->paquete_id);

        AuditoriaTabla::crear([
            'id_recurso' => $pago->id,
            'nombre_recurso' => Pago::class,
            'descripcion_recurso' => 'Pago #' . $pago->id,
            'accion' => AccionAuditoriaEnum::ELIMINAR,
            'recurso_original' => $pago->toJson(),
        ]);

        return $pago->delete();
    }
}
