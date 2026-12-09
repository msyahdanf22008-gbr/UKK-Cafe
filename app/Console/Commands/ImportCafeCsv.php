<?php

namespace App\Console\Commands;

use App\Models\Ingredient;
use App\Models\Menu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportCafeCsv extends Command
{
    protected $signature = 'cafe:import {directory : Folder containing bahan.csv, menu.csv, and resep.csv}';

    protected $description = 'Import and normalize the cafe starter CSV files';

    public function handle(): int
    {
        $directory = rtrim($this->argument('directory'), '\\/');
        $paths = [
            'ingredients' => $directory.DIRECTORY_SEPARATOR.'bahan.csv',
            'menus' => $directory.DIRECTORY_SEPARATOR.'menu.csv',
            'recipes' => $directory.DIRECTORY_SEPARATOR.'resep.csv',
        ];

        foreach ($paths as $path) {
            if (! is_file($path)) {
                $this->error("File tidak ditemukan: {$path}");

                return self::FAILURE;
            }
        }

        $ingredientRows = $this->readCsv($paths['ingredients']);
        $menuRows = $this->readCsv($paths['menus']);
        $recipeRows = $this->readCsv($paths['recipes']);
        $importedIngredients = 0;
        $importedMenus = 0;
        $importedRecipes = 0;

        DB::transaction(function () use (
            $ingredientRows,
            $menuRows,
            $recipeRows,
            &$importedIngredients,
            &$importedMenus,
            &$importedRecipes
        ) {
            foreach ($ingredientRows as $index => $row) {
                $name = trim((string) $this->value($row, ['nama bahan', 'nama', 'name', 'bahan']));
                $unit = $this->normalizeUnit((string) $this->value($row, ['satuan', 'unit']));
                $stock = $this->number($this->value($row, ['stok awal', 'stok', 'stock', 'jumlah'], '0'));
                $price = $this->number($this->value(
                    $row,
                    ['harga per satuan', 'harga', 'price per unit', 'price'],
                    '0'
                ));

                if ($name === '' || ! $unit || $stock < 0 || $price < 0) {
                    $this->warn('Bahan baris '.($index + 2).' dilewati: nama, satuan, stok, atau harga tidak valid.');

                    continue;
                }

                [$baseUnit, $factor] = $unit;
                $ingredient = Ingredient::query()
                    ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
                    ->first();

                $attributes = [
                    'name' => $name,
                    'base_unit' => $baseUnit,
                    'stock' => round($stock * $factor, 3),
                    'minimum_stock' => 0,
                    'price_per_unit' => round($price / $factor, 2),
                    'price_updated_at' => now(),
                ];

                if ($ingredient) {
                    $ingredient->update($attributes);
                } else {
                    $ingredient = Ingredient::query()->create($attributes);
                }

                $importedIngredients++;
            }

            $menuCodes = [];
            foreach ($menuRows as $index => $row) {
                $name = trim((string) $this->value($row, ['nama menu', 'nama', 'menu', 'name']));
                $price = $this->number($this->value($row, ['harga jual', 'harga', 'price'], '0'));

                if ($name === '' || $price < 0) {
                    $this->warn('Menu baris '.($index + 2).' dilewati: nama atau harga tidak valid.');

                    continue;
                }

                $menu = Menu::query()
                    ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
                    ->first();
                $attributes = [
                    'name' => $name,
                    'category' => trim((string) $this->value($row, ['kategori', 'category'], 'Minuman')) ?: 'Minuman',
                    'price' => $price,
                    'is_active' => true,
                ];

                if ($menu) {
                    $menu->update($attributes);
                } else {
                    $menu = Menu::query()->create($attributes);
                }

                $code = trim((string) $this->value($row, ['kode menu', 'kode', 'code']));
                if ($code !== '') {
                    $menuCodes[$code] = $menu->id;
                }
                $importedMenus++;
            }

            $ingredients = Ingredient::query()->get();
            $menus = Menu::query()->get();
            $recipes = [];

            foreach ($recipeRows as $index => $row) {
                $menuCode = trim((string) $this->value($row, ['kode menu', 'kode', 'code']));
                $menuName = trim((string) $this->value($row, ['nama menu', 'menu', 'name menu']));
                $ingredientName = trim((string) $this->value($row, ['nama bahan', 'bahan', 'ingredient']));
                $quantity = $this->number($this->value($row, ['takaran', 'jumlah', 'quantity']));
                $menu = isset($menuCodes[$menuCode])
                    ? $menus->firstWhere('id', $menuCodes[$menuCode])
                    : $menus->first(fn (Menu $item) => mb_strtolower(trim($item->name)) === mb_strtolower($menuName));
                $ingredient = $this->matchIngredient($ingredientName, $ingredients);

                if (! $menu || ! $ingredient || $quantity <= 0) {
                    $this->warn('Resep baris '.($index + 2).' dilewati: menu/bahan tidak cocok atau takaran tidak valid.');

                    continue;
                }

                $sourceUnit = $this->value($row, ['satuan', 'unit']);
                $factor = 1;
                if ($sourceUnit !== null && trim((string) $sourceUnit) !== '') {
                    $normalized = $this->normalizeUnit((string) $sourceUnit);
                    if (! $normalized || $normalized[0] !== $ingredient->base_unit) {
                        $this->warn('Resep baris '.($index + 2).' dilewati: satuan resep tidak cocok dengan bahan.');

                        continue;
                    }
                    $factor = $normalized[1];
                }

                $recipes[$menu->id][$ingredient->id] = ($recipes[$menu->id][$ingredient->id] ?? 0)
                    + round($quantity * $factor, 3);
            }

            foreach ($recipes as $menuId => $items) {
                Menu::query()->findOrFail($menuId)->ingredients()->sync(
                    collect($items)->mapWithKeys(fn (float $quantity, int $ingredientId) => [
                        $ingredientId => ['quantity' => $quantity],
                    ])
                );
                $importedRecipes += count($items);
            }
        });

        $this->info("Impor selesai: {$importedIngredients} bahan, {$importedMenus} menu, {$importedRecipes} resep.");

        return self::SUCCESS;
    }

    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException("Tidak dapat membaca file {$path}.");
        }

        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);

            return [];
        }

        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        rewind($handle);
        $headers = fgetcsv($handle, 0, $delimiter);

        if ($headers === false) {
            fclose($handle);

            return [];
        }

        $headers = array_map(fn ($header) => $this->normalizeHeader((string) $header), $headers);
        $rows = [];

        while (($values = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }

            $values = array_pad($values, count($headers), null);
            $rows[] = array_combine($headers, array_slice($values, 0, count($headers)));
        }

        fclose($handle);

        return $rows;
    }

    private function normalizeHeader(string $header): string
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', $header);

        $header = str_replace('_', ' ', mb_strtolower(trim($header)));

        return trim(preg_replace('/\s+/', ' ', $header));
    }

    private function value(array $row, array $aliases, mixed $default = null): mixed
    {
        foreach ($aliases as $alias) {
            $key = $this->normalizeHeader($alias);
            if (array_key_exists($key, $row) && $row[$key] !== null && trim((string) $row[$key]) !== '') {
                return $row[$key];
            }
        }

        return $default;
    }

    private function number(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        $value = preg_replace('/[^\d,.-]/u', '', (string) $value);
        if (str_contains($value, ',') && str_contains($value, '.')) {
            $value = strrpos($value, ',') > strrpos($value, '.')
                ? str_replace(',', '.', str_replace('.', '', $value))
                : str_replace(',', '', $value);
        } elseif (str_contains($value, ',')) {
            $value = str_replace(',', '.', $value);
        }

        return is_numeric($value) ? (float) $value : -1;
    }

    private function normalizeUnit(string $unit): ?array
    {
        return match (mb_strtolower(trim($unit))) {
            'g', 'gram', 'grama', 'grams' => ['g', 1],
            'kg', 'kilogram', 'kilograms' => ['g', 1000],
            'ml', 'mililiter', 'milliliter', 'milliliters' => ['ml', 1],
            'l', 'liter', 'litre', 'liter(s)' => ['ml', 1000],
            'pcs', 'pc', 'buah', 'piece', 'pieces' => ['pcs', 1],
            default => null,
        };
    }

    private function matchIngredient(string $name, $ingredients): ?Ingredient
    {
        if ($name === '') {
            return null;
        }

        $target = mb_strtolower(trim($name));
        $exact = $ingredients->first(fn (Ingredient $ingredient) => mb_strtolower(trim($ingredient->name)) === $target);
        if ($exact) {
            return $exact;
        }

        $matches = $ingredients->map(fn (Ingredient $ingredient) => [
            'ingredient' => $ingredient,
            'distance' => levenshtein($target, mb_strtolower(trim($ingredient->name))),
        ])->filter(function (array $candidate) use ($target) {
            $maximumDistance = max(1, (int) floor(mb_strlen($target) * 0.2));

            return $candidate['distance'] <= $maximumDistance;
        })->sortBy('distance')->values();

        if ($matches->isEmpty() || ($matches->count() > 1 && $matches[0]['distance'] === $matches[1]['distance'])) {
            return null;
        }

        return $matches[0]['ingredient'];
    }
}
