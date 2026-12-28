<?php

namespace App\Services\Ai\Templates;

use InvalidArgumentException;

final class Registry
{
    /** @var list<class-string<Template>> */
    public const TEMPLATES = [
        PlanDraft::class,
        QuizQuestions::class,
        ReportComment::class,
        SubmissionFeedback::class,
        CommissionMinutes::class,
        PiarEasyRead::class,
    ];

    /** @return array<string, Template> clave → plantilla */
    public static function all(): array
    {
        $out = [];
        foreach (self::TEMPLATES as $class) {
            $out[$class::KEY] = new $class;
        }

        return $out;
    }

    /** Acepta la clave sola o «clave@versión». */
    public static function get(string $key): Template
    {
        $key = explode('@', $key)[0];

        return self::all()[$key] ?? throw new InvalidArgumentException("Plantilla de IA desconocida: {$key}");
    }

    public static function keys(): array
    {
        return array_keys(self::all());
    }
}
