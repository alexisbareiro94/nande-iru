<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Expression as ExpressionContract;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Grammar;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Normalizer;

class SearchNormalizer
{
    private const ACCENTED_CHARS = 'ÁÀÂÄÃÅÉÈÊËẼÍÌÎÏĨÓÒÔÖÕØÚÙÛÜŨÝŸŶỸÑÇáàâäãåéèêëẽíìîïĩóòôöõøúùûüũýÿŷỹñç';

    private const ASCII_CHARS = 'aaaaaaeeeeeiiiiioooooouuuuuyyyyncaaaaaaeeeeeiiiiioooooouuuuuyyyync';

    private const COMBINING_DIACRITICS = "\u{0301}\u{0300}\u{0302}\u{0308}\u{0303}\u{030A}\u{0327}";

    /**
     * @var array<string, string>
     */
    private const EXTRA_CHAR_MAP = [
        'Á' => 'a', 'À' => 'a', 'Â' => 'a', 'Ä' => 'a', 'Ã' => 'a', 'Å' => 'a',
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
        'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e', 'Ẽ' => 'e',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'ẽ' => 'e',
        'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i', 'Ĩ' => 'i',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ĩ' => 'i',
        'Ó' => 'o', 'Ò' => 'o', 'Ô' => 'o', 'Ö' => 'o', 'Õ' => 'o', 'Ø' => 'o',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ø' => 'o',
        'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u', 'Ũ' => 'u',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ũ' => 'u',
        'Ý' => 'y', 'Ÿ' => 'y', 'Ŷ' => 'y', 'Ỹ' => 'y',
        'ý' => 'y', 'ÿ' => 'y', 'ŷ' => 'y', 'ỹ' => 'y',
        'Ñ' => 'n', 'ñ' => 'n',
        'Ç' => 'c', 'ç' => 'c',
    ];

    /**
     * Normaliza un texto removiendo acentos/diacríticos y convirtiendo a minúsculas.
     */
    public static function normalize(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        if (class_exists(Normalizer::class)) {
            $decomposed = Normalizer::normalize($trimmed, Normalizer::FORM_D);
            if (is_string($decomposed)) {
                $stripped = preg_replace('/\p{Mn}+/u', '', $decomposed);
                if (is_string($stripped)) {
                    $trimmed = $stripped;
                }
            }
        }

        $mapped = strtr($trimmed, self::EXTRA_CHAR_MAP);

        return mb_strtolower($mapped, 'UTF-8');
    }

    /**
     * Escapa comodines de LIKE usando '!' como carácter de escape.
     */
    public static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * Aplica una búsqueda insensible a acentos y mayúsculas/minúsculas sobre una o más columnas.
     *
     * @template TModel of Model
     *
     * @param  EloquentBuilder<TModel>|QueryBuilder  $query
     * @param  string|list<string>  $columns
     */
    public static function whereLike(
        EloquentBuilder|QueryBuilder $query,
        string|array $columns,
        string $term,
        string $boolean = 'and'
    ): void {
        $normalized = self::normalize($term);
        if ($normalized === '') {
            return;
        }

        $columnList = is_array($columns) ? $columns : [$columns];
        if ($columnList === []) {
            return;
        }

        $pattern = '%'.self::escapeLike($normalized).'%';

        if (count($columnList) === 1) {
            $query->whereRaw(self::likeExpression($query, $columnList[0]), [$pattern], $boolean);

            return;
        }

        $query->where(function (EloquentBuilder|QueryBuilder $sub) use ($columnList, $pattern): void {
            foreach ($columnList as $index => $column) {
                $sub->whereRaw(
                    self::likeExpression($sub, $column),
                    [$pattern],
                    $index === 0 ? 'and' : 'or'
                );
            }
        }, null, null, $boolean);
    }

    /**
     * Aplica una búsqueda insensible a acentos y mayúsculas/minúsculas con operador OR.
     *
     * @template TModel of Model
     *
     * @param  EloquentBuilder<TModel>|QueryBuilder  $query
     * @param  string|list<string>  $columns
     */
    public static function orWhereLike(
        EloquentBuilder|QueryBuilder $query,
        string|array $columns,
        string $term
    ): void {
        self::whereLike($query, $columns, $term, 'or');
    }

    /**
     * Construye la expresión SQL que normaliza la columna y la compara con LIKE.
     *
     * @template TModel of Model
     *
     * @param  EloquentBuilder<TModel>|QueryBuilder  $query
     */
    private static function likeExpression(EloquentBuilder|QueryBuilder $query, string $column): ExpressionContract
    {
        $connection = $query->getConnection();
        $driver = $connection instanceof Connection ? $connection->getDriverName() : 'pgsql';
        $from = self::ACCENTED_CHARS.self::COMBINING_DIACRITICS;
        $to = self::ASCII_CHARS;
        $charMap = self::EXTRA_CHAR_MAP;

        return new class($column, $driver, $from, $to, $charMap) implements ExpressionContract
        {
            /**
             * @param  array<string, string>  $charMap
             */
            public function __construct(
                private readonly string $column,
                private readonly string $driver,
                private readonly string $from,
                private readonly string $to,
                private readonly array $charMap,
            ) {}

            public function getValue(Grammar $grammar): string
            {
                $wrapped = $grammar->wrap($this->column);

                if ($this->driver === 'pgsql') {
                    return "LOWER(translate(CAST({$wrapped} AS TEXT), '{$this->from}', '{$this->to}')) LIKE ? ESCAPE '!'";
                }

                $expr = "CAST({$wrapped} AS TEXT)";
                foreach ($this->charMap as $fromChar => $toChar) {
                    $expr = "REPLACE({$expr}, '{$fromChar}', '{$toChar}')";
                }

                return "LOWER({$expr}) LIKE ? ESCAPE '!'";
            }
        };
    }
}
