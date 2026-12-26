<?php

namespace App\Support;

/**
 * Protocolos de la ruta de atención integral para la convivencia escolar
 * (Decreto 1965 de 2013, artículos 42, 43 y 44). Cada paso: código, título, orientación y días hábiles de plazo.
 */
final class CoexistenceProtocol
{
    private const HEALTH = ['atencion_salud', 'Garantizar la atención en salud si hubo daño', 'Brindar atención inmediata en salud física y mental a los afectados (remisión a la entidad competente) y dejar constancia.', 0];

    private const FAMILY = ['informar_acudientes', 'Informar a los acudientes de los estudiantes involucrados', 'Informar de manera inmediata a padres, madres o acudientes de todos los estudiantes involucrados y dejar constancia.', 0];

    private const PROTECTION = ['medidas_proteccion', 'Adoptar medidas de protección', 'Adoptar medidas para proteger a los involucrados de posibles acciones en su contra y dejar constancia.', 1];

    /** @var array<int, list<array{0: string, 1: string, 2: string, 3: int}>> */
    public const STEPS = [
        1 => [
            ['mediacion', 'Reunir a las partes y mediar', 'Reunir inmediatamente a las partes involucradas y mediar de manera pedagógica para que expongan sus puntos de vista.', 1],
            ['solucion', 'Acordar la solución y los compromisos', 'Fijar la forma de solución de manera imparcial, equitativa y justa, encaminada a reparar los daños, restablecer los derechos y la reconciliación.', 3],
            ['seguimiento', 'Hacer seguimiento', 'Verificar si la solución fue efectiva o si se requiere acudir al protocolo de situaciones tipo II o III.', 15],
        ],
        2 => [
            self::HEALTH,
            self::FAMILY,
            self::PROTECTION,
            ['descargos', 'Escuchar a las partes (descargos)', 'Generar espacios para que las partes y sus acudientes expongan lo sucedido, preservando el derecho a la intimidad y la confidencialidad.', 3],
            ['acciones_restaurativas', 'Definir acciones restaurativas y consecuencias', 'Determinar las acciones que busquen la reparación de los daños y el restablecimiento de los derechos, y las consecuencias aplicables según el manual de convivencia.', 5],
            ['comite', 'Informar al comité escolar de convivencia', 'El presidente del comité informa a los demás integrantes; el comité analiza el caso y hace seguimiento.', 5],
            ['seguimiento', 'Hacer seguimiento', 'Verificar el cumplimiento de las acciones acordadas y la efectividad de la solución.', 30],
        ],
        3 => [
            self::HEALTH,
            self::FAMILY,
            ['policia', 'Informar a la Policía de Infancia y Adolescencia', 'El presidente del comité escolar de convivencia informa de inmediato a la Policía Nacional y deja constancia.', 0],
            ['comite', 'Citar al comité escolar de convivencia', 'Citar a los integrantes del comité y ponerlos en conocimiento del caso, guardando reserva de la información.', 1],
            self::PROTECTION,
            ['siuce', 'Reportar en el SIUCE', 'Reportar la situación en el Sistema de Información Unificado de Convivencia Escolar.', 2],
            ['seguimiento', 'Hacer seguimiento con las autoridades', 'Hacer seguimiento a la situación por parte del comité escolar de convivencia y de la autoridad que asumió el conocimiento.', 30],
        ],
    ];
}
