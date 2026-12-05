<?php

namespace App\Http\Controllers;

use App\Console\Commands\OptimizeBrandLogos;
use App\Models\Manufacturers;
use Illuminate\Http\Request;

class ManufacturersController extends Controller
{
    public function getManufacturers($type = null)
    {
        if ($type) {
            $manufacturers = Manufacturers::whereLike('linkingType', "%$type%" )->get();
        } else {
            $manufacturers = Manufacturers::all();
        }

        // Logos copiados y optimizados en nuestro servidor (marcas:optimizar-logos, PERF-01):
        // se devuelve la copia si existe y corresponde al logo actual de la marca. El ?v=
        // cambia si cambia el logo, porque el navegador guarda la copia 30 días
        $copias = $this->copiasDeLogos();

        if ($copias) {
            $manufacturers->each(function (Manufacturers $marca) use ($copias) {
                $copia = $copias[$marca->id] ?? null;

                if ($copia && $copia['origen'] === $marca->image && is_file(public_path(OptimizeBrandLogos::CARPETA.'/'.$copia['archivo']))) {
                    $marca->image = asset(OptimizeBrandLogos::CARPETA.'/'.$copia['archivo']).'?v='.substr(md5($copia['origen']), 0, 8);
                }
            });
        }

        return response()->json($manufacturers);
    }

    private function copiasDeLogos(): array
    {
        $ruta = storage_path(OptimizeBrandLogos::MANIFIESTO);

        return is_file($ruta) ? json_decode(file_get_contents($ruta), true) ?: [] : [];
    }
}
