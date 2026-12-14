<?php

namespace App\Services;

class PriceListParserService
{
    /**
     * Parsea una lista de precios en texto plano enviada por un distribuidor.
     *
     * @return array{
     *     items: list<array{
     *         index: int,
     *         linea_numero: int,
     *         linea_original: string,
     *         aro: ?string,
     *         medida_display: string,
     *         medida_base: string,
     *         sufijo: ?string,
     *         medida_normalizada: string,
     *         medida_base_normalizada: string,
     *         precio_usd: float
     *     }>,
     *     lineas_no_reconocidas: list<array{
     *         linea_numero: int,
     *         texto: string
     *     }>,
     *     advertencias: list<string>,
     *     total_lineas_procesadas: int
     * }
     */
    public function parse(string $rawText): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $rawText) ?: [];

        $itemsByNormalized = [];
        $lineasNoReconocidas = [];
        $advertencias = [];
        $currentAro = null;
        $totalProcesadas = 0;

        foreach ($lines as $idx => $rawLine) {
            $lineNumber = $idx + 1;
            $cleaned = $this->cleanLine($rawLine);

            if ($cleaned === '') {
                continue;
            }

            $totalProcesadas++;

            if (preg_match('/^(?:[^\p{L}\p{N}]*)?(?:ARO|RIN)\s*(\d{2}(?:\.\d)?)\b/iu', $cleaned, $aroMatch) === 1) {
                $currentAro = $aroMatch[1];

                continue;
            }

            $parsed = $this->parseProductLine($cleaned, $currentAro);

            if ($parsed !== null) {
                $normKey = $parsed['medida_normalizada'];

                if (isset($itemsByNormalized[$normKey])) {
                    $advertencias[] = "La medida {$parsed['medida_display']} apareció más de una vez (se tomó la línea {$lineNumber}: {$parsed['precio_usd']} USD).";
                }

                $itemsByNormalized[$normKey] = [
                    'index' => 0,
                    'linea_numero' => $lineNumber,
                    'linea_original' => trim($rawLine),
                    'aro' => $parsed['aro'],
                    'medida_display' => $parsed['medida_display'],
                    'medida_base' => $parsed['medida_base'],
                    'sufijo' => $parsed['sufijo'],
                    'medida_normalizada' => $parsed['medida_normalizada'],
                    'medida_base_normalizada' => $parsed['medida_base_normalizada'],
                    'precio_usd' => $parsed['precio_usd'],
                ];

                continue;
            }

            if (preg_match('/\d/', $cleaned) === 1) {
                $lineasNoReconocidas[] = [
                    'linea_numero' => $lineNumber,
                    'texto' => trim($rawLine),
                ];
            }
        }

        $items = [];
        $index = 0;
        foreach ($itemsByNormalized as $item) {
            $item['index'] = $index++;
            $items[] = $item;
        }

        return [
            'items' => $items,
            'lineas_no_reconocidas' => $lineasNoReconocidas,
            'advertencias' => array_values(array_unique($advertencias)),
            'total_lineas_procesadas' => $totalProcesadas,
        ];
    }

    /**
     * Normaliza una medida de cubierta para comparación (mayúsculas y sin espacios).
     */
    public function normalizeMeasure(string $measure): string
    {
        $cleaned = strtoupper(trim($measure));
        $cleaned = preg_replace('/\s+/', '', $cleaned) ?? $cleaned;

        return $cleaned;
    }

    /**
     * Separa la medida base y un posible sufijo (ej. HT, AT, MT, LT, XL) desde un texto de medida.
     *
     * @return array{base: string, sufijo: ?string, aro: ?string}
     */
    public function extractBaseAndSuffix(string $measure): array
    {
        $cleaned = strtoupper(trim($measure));
        $cleaned = preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned;

        $measurePattern = '/^('
            .'\d{3}\s*\/\s*\d{2,3}(?:\.\d)?\s*(?:Z?R|[-])\s*\d{2}(?:\.\d)?C?'
            .'|\d{2}\s*X\s*\d{1,2}(?:\.\d{1,2})?\s*(?:R|[-])\s*\d{2}(?:\.\d)?(?:LT|C)?'
            .'|\d{1,3}(?:\.\d{1,2})?\s*(?:R|[-])\s*\d{2}(?:\.\d)?C?'
            .')(?:\s+([A-Z0-9\/]+))?$/i';

        if (preg_match($measurePattern, $cleaned, $matches) === 1) {
            $base = $this->normalizeMeasure($matches[1]);
            $sufijo = isset($matches[2]) && trim($matches[2]) !== '' ? strtoupper(trim($matches[2])) : null;
            $aro = $this->extractAroFromBase($base);

            return [
                'base' => $base,
                'sufijo' => $sufijo,
                'aro' => $aro,
            ];
        }

        return [
            'base' => $this->normalizeMeasure($cleaned),
            'sufijo' => null,
            'aro' => $this->extractAroFromBase($cleaned),
        ];
    }

    /**
     * Redondea hacia arriba un monto en Guaraníes al múltiplo especificado.
     */
    public function roundUpGuaranies(float $amount, int $step): int
    {
        if ($amount <= 0) {
            return 0;
        }

        $cleanAmount = round($amount, 4);

        if ($step <= 1) {
            return (int) ceil($cleanAmount);
        }

        return (int) (ceil($cleanAmount / $step) * $step);
    }

    private function cleanLine(string $line): string
    {
        // Quitar selectores de variación y caracteres de ancho cero habituales en emojis de WhatsApp
        $cleaned = preg_replace('/[\x{FE0E}\x{FE0F}\x{200B}-\x{200D}\x{FEFF}]/u', '', $line) ?? $line;

        return trim($cleaned);
    }

    /**
     * @return array{
     *     aro: ?string,
     *     medida_display: string,
     *     medida_base: string,
     *     sufijo: ?string,
     *     medida_normalizada: string,
     *     medida_base_normalizada: string,
     *     precio_usd: float
     * }|null
     */
    private function parseProductLine(string $cleaned, ?string $fallbackAro): ?array
    {
        $measurePart = '('
            .'\d{3}\s*\/\s*\d{2,3}(?:\.\d)?\s*(?:Z?R|[-])\s*\d{2}(?:\.\d)?C?'
            .'|\d{2}\s*[xX]\s*\d{1,2}(?:\.\d{1,2})?\s*(?:R|[-])\s*\d{2}(?:\.\d)?(?:LT|C)?'
            .'|\d{1,3}(?:\.\d{1,2})?\s*(?:R|[-])\s*\d{2}(?:\.\d)?C?'
            .')';

        $suffixPart = '(?:\s+((?:(?!USD\b|US\$)(?=[A-Z0-9\/]*[A-Z])[A-Z0-9]{1,5}(?:\/[A-Z0-9]{1,3})?)(?:\s+(?!USD\b|US\$)(?=[A-Z0-9\/]*[A-Z])[A-Z0-9]{1,4})?))?';

        $pricePart = '(?:'
            .'(?:US\$|USD|\$)\s*(\d+(?:[.,]\d{1,2})?)'
            .'|(\d+(?:[.,]\d{1,2})?)\s*(?:US\$|USD|\$)'
            .'|(?<=[=:\x{2013}\x{2014}-])\s*(\d+(?:[.,]\d{1,2})?)'
            .')';

        $pattern = '/^[^\p{L}\p{N}]*'.$measurePart.$suffixPart.'\s*(?:[=:\x{2013}\x{2014}-]|\s)+\s*'.$pricePart.'(?:\s*[^\p{L}\p{N}]*)$/iu';

        if (preg_match($pattern, $cleaned, $matches) !== 1) {
            return null;
        }

        $rawBase = $matches[1];
        $rawSuffix = isset($matches[2]) && trim($matches[2]) !== '' ? strtoupper(trim(preg_replace('/\s+/', ' ', $matches[2]) ?? $matches[2])) : null;
        $rawPrice = ($matches[3] ?? '') ?: (($matches[4] ?? '') ?: ($matches[5] ?? ''));

        if ($rawPrice === '') {
            return null;
        }

        $priceUsd = (float) str_replace(',', '.', $rawPrice);

        if ($priceUsd <= 0) {
            return null;
        }

        $baseNormalized = $this->normalizeMeasure($rawBase);
        $suffixNormalized = $rawSuffix !== null ? str_replace('/', '', $this->normalizeMeasure($rawSuffix)) : null;
        $display = $rawSuffix !== null ? "{$baseNormalized} {$rawSuffix}" : $baseNormalized;
        $fullNormalized = $suffixNormalized !== null ? "{$baseNormalized}{$suffixNormalized}" : $baseNormalized;
        $aro = $this->extractAroFromBase($baseNormalized) ?? $fallbackAro;

        return [
            'aro' => $aro,
            'medida_display' => $display,
            'medida_base' => $baseNormalized,
            'sufijo' => $rawSuffix,
            'medida_normalizada' => $fullNormalized,
            'medida_base_normalizada' => $baseNormalized,
            'precio_usd' => round($priceUsd, 2),
        ];
    }

    private function extractAroFromBase(string $base): ?string
    {
        if (preg_match('/(?:Z?R|[-])(\d{2}(?:\.\d)?)C?(?:LT)?$/i', $base, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }
}
