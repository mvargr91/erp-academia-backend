<?php

namespace App\Http\Controllers\Academia;

use Exception;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Models\Academia\Sede;
use App\Support\CorreoUnico;
use App\Models\Academia\Alumno;
use App\Services\Academia\ExportacionAlumnos;
use App\Services\Academia\ImportacionCorrecciones;
use App\Support\Academias\GestorAcademias;
use App\Support\NombreCompleto;
use Illuminate\Support\Facades\Validator;

class AlumnoController extends Controller
{
    public function index(Request $request)
    {
        try {
            $datos = $request->all();
            if (!$request->ligera) {
                $validator = Validator::make($datos, [
                    'limite' => 'integer|between:1,500'
                ]);

                if ($validator->fails()) {
                    return response(
                        get_response_body(format_messages_validator($validator)),
                        Response::HTTP_BAD_REQUEST
                    );
                }
            }

            if ($request->ligera) {
                $alumnos = Alumno::obtenerColeccionLigera($datos);
            } else {
                if (isset($datos['ordenar_por'])) {
                    $datos['ordenar_por'] = format_order_by_attributes($datos);
                }
                $alumnos = Alumno::obtenerColeccion($datos);
            }
            return response($alumnos, Response::HTTP_OK);
        } catch (Exception $e) {
            return response($e->getMessage(), Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function store(Request $request)
    {
        DB::beginTransaction();
        try {
            $datos = NombreCompleto::aplicar($request->all());
            $datos['sede_id'] = Sede::resolver($datos['sede_id'] ?? null);
            $validator = Validator::make($datos, [
                'usuario_id' => 'integer|nullable|exists:usuarios,id',
                'sede_id' => 'integer|required|exists:sedes,id',
                'nombres' => 'string|required|max:100',
                'apellidos' => 'string|nullable|max:100',
                'documento' => 'string|nullable|max:30',
                'telefono' => 'string|nullable|max:30',
                'correo' => 'email|required|max:150',
                'fecha_nacimiento' => 'date|nullable',
                'direccion' => 'string|nullable|max:255',
                'contacto_emergencia' => 'string|nullable|max:150',
                'telefono_emergencia' => 'string|nullable|max:30',
                'estado' => 'boolean|required',
            ], ['correo.required' => 'El correo es obligatorio.', 'correo.email' => 'El correo no es válido.', 'sede_id.required' => 'Elige la sede del alumno.']);
            CorreoUnico::validarPersona($validator, 'alumnos', $datos);

            if ($validator->fails()) {
                return response(
                    get_response_body(format_messages_validator($validator)),
                    Response::HTTP_BAD_REQUEST
                );
            }

            $alumno = Alumno::modificarOCrear($datos);

            if ($alumno) {
                DB::commit();
                return response(
                    get_response_body(['El alumno ha sido creado.', 2], $alumno),
                    Response::HTTP_CREATED
                );
            } else {
                DB::rollback();
                return response(get_response_body(['Ocurrió un error al intentar crear el alumno.']), Response::HTTP_CONFLICT);
            }
        } catch (Exception $e) {
            DB::rollback();
            return response(get_response_body([$e->getMessage()]), Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /** Excel de validación: alumnos por curso con lo que debe cada uno. GET /v1/alumnos/exportar-por-curso */
    public function exportarPorCurso()
    {
        try {
            $academia = GestorAcademias::actual();
            $codigo = $academia->codigo ?? 'academia';
            $archivo = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'alumnos-' . uniqid('', true) . '.xlsx';
            (new ExportacionAlumnos())->generar($archivo, 'Alumnos ' . ($academia->nombre ?? ''));
            return response()->download($archivo, "alumnos-por-curso-{$codigo}-" . date('Y-m-d') . '.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend();
        } catch (Exception $e) {
            return response(get_response_body([$e->getMessage()]), Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Sube el Excel de alumnos por curso con correcciones (pareja, valor especial, retiros, nuevas matrículas).
     * POST /v1/alumnos/importar-correcciones { archivo: .xlsx, confirmar: bool }
     * Sin confirmar solo simula y devuelve los cambios y ajustes de precio (vista previa); no guarda nada.
     */
    public function importarCorrecciones(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'archivo' => 'required|file|mimes:xlsx|max:10240',
            'confirmar' => 'nullable|boolean',
        ], [
            'archivo.required' => 'Elija el archivo Excel con las correcciones.',
            'archivo.mimes' => 'El archivo debe ser un Excel (.xlsx).',
        ]);
        if ($validator->fails()) {
            return response(get_response_body(format_messages_validator($validator)), Response::HTTP_BAD_REQUEST);
        }
        try {
            $confirmar = $request->boolean('confirmar');
            $resultado = (new ImportacionCorrecciones())->procesar($request->file('archivo')->getRealPath(), $confirmar);
            $estado = $confirmar && $resultado['errores'] ? Response::HTTP_CONFLICT : Response::HTTP_OK;
            return response($resultado, $estado);
        } catch (Exception $e) {
            return response(get_response_body([$e->getMessage()]), Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /** Estado de cuenta: saldos, cobros y pagos del alumno. GET /v1/alumnos/{id}/estado-cuenta */
    public function estadoCuenta($id)
    {
        if (!DB::table('alumnos')->where('id', $id)->exists()) {
            return response(get_response_body(['El alumno no existe.']), Response::HTTP_NOT_FOUND);
        }
        return response(Alumno::estadoCuenta($id), Response::HTTP_OK);
    }

    public function show($id)
    {
        try {
            $datos['id'] = $id;
            $validator = Validator::make($datos, [
                'id' => 'integer|required|exists:alumnos,id'
            ]);

            if ($validator->fails()) {
                return response(
                    get_response_body(format_messages_validator($validator)),
                    Response::HTTP_BAD_REQUEST
                );
            }

            return response(Alumno::cargar($id), Response::HTTP_OK);
        } catch (Exception $e) {
            return response(null, Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function update(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $datos = NombreCompleto::aplicar($request->all());
            $datos['sede_id'] = Sede::resolver($datos['sede_id'] ?? null);
            $datos['id'] = $id;
            $validator = Validator::make($datos, [
                'id' => 'integer|required|exists:alumnos,id',
                'usuario_id' => 'integer|nullable|exists:usuarios,id',
                'sede_id' => 'integer|required|exists:sedes,id',
                'nombres' => 'string|required|max:100',
                'apellidos' => 'string|nullable|max:100',
                'documento' => 'string|nullable|max:30',
                'telefono' => 'string|nullable|max:30',
                'correo' => 'email|required|max:150',
                'fecha_nacimiento' => 'date|nullable',
                'direccion' => 'string|nullable|max:255',
                'contacto_emergencia' => 'string|nullable|max:150',
                'telefono_emergencia' => 'string|nullable|max:30',
                'estado' => 'boolean|required',
            ], ['correo.required' => 'El correo es obligatorio.', 'correo.email' => 'El correo no es válido.', 'sede_id.required' => 'Elige la sede del alumno.']);
            CorreoUnico::validarPersona($validator, 'alumnos', $datos, (int) $id);

            if ($validator->fails()) {
                return response(
                    get_response_body(format_messages_validator($validator)),
                    Response::HTTP_BAD_REQUEST
                );
            }

            $alumno = Alumno::modificarOCrear($datos);
            if ($alumno) {
                DB::commit();
                return response(
                    get_response_body(['El alumno ha sido modificado.', 1], $alumno),
                    Response::HTTP_OK
                );
            } else {
                DB::rollback();
                return response(get_response_body(['Ocurrió un error al intentar modificar el alumno.']), Response::HTTP_CONFLICT);
            }
        } catch (Exception $e) {
            DB::rollback();
            return response(get_response_body([$e->getMessage()]), Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function destroy($id)
    {
        DB::beginTransaction();
        try {
            $datos['id'] = $id;
            $validator = Validator::make($datos, [
                'id' => 'integer|required|exists:alumnos,id'
            ]);

            if ($validator->fails()) {
                return response(
                    get_response_body(format_messages_validator($validator)),
                    Response::HTTP_BAD_REQUEST
                );
            }

            if (DB::table('vacacional_inscripciones')->where('alumno_id', $id)->exists()) {
                DB::rollback();
                return response(get_response_body(['El alumno tiene inscripciones a vacacionales: márcalo como inactivo en lugar de eliminarlo.']),
                    Response::HTTP_CONFLICT);
            }
            $eliminado = Alumno::eliminar($id);
            if ($eliminado) {
                DB::commit();
                return response(
                    get_response_body(['El alumno ha sido eliminado.', 3]),
                    Response::HTTP_OK
                );
            } else {
                DB::rollback();
                return response(get_response_body(['Ocurrió un error al intentar eliminar el alumno.']), Response::HTTP_CONFLICT);
            }
        } catch (Exception $e) {
            DB::rollback();
            return response(null, Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
