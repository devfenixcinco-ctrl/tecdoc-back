<?php

namespace App\Console\Commands;

use App\Models\Manufacturers;
use App\Services\ClientRegistry;
use App\Services\TecdocClient;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Llena la tabla de marcas de vehículos del catálogo con los fabricantes de TecDoc.
 *
 * Antes era la ruta pública GET /api/sync-manufacturers: cualquier visitante podía
 * lanzarla y gastar consultas de la cuenta TecDoc del cliente. Ahora solo se ejecuta
 * desde el servidor.
 */
class SyncManufacturers extends Command
{
    protected $signature = 'fabricantes:sincronizar {--client= : Cliente cuya cuenta y país se usan (por defecto, el principal)}';

    protected $description = 'Sincroniza las marcas de vehículos del catálogo con TecDoc';

    public function handle(TecdocClient $tecdoc, ClientRegistry $clients): int
    {
        $client = $this->option('client') ?: $clients->default();

        if (! $clients->has($client)) {
            $this->error("No existe el cliente \"{$client}\".");

            return self::FAILURE;
        }

        try {
            $response = $tecdoc->call($client, 'getManufacturers2', [
                'country' => $clients->get($client)['country'],
                'linkingTargetType' => 'VOLB',
            ]);
        } catch (RuntimeException $e) {
            $this->error('Error al consultar TecDoc: '.$e->getMessage());

            return self::FAILURE;
        }

        $manufacturers = data_get($response, 'data.array');

        if (empty($manufacturers)) {
            $this->warn('TecDoc no devolvió fabricantes.');

            return self::SUCCESS;
        }

        foreach ($manufacturers as $item) {
            Manufacturers::updateOrCreate(
                ['id' => $item['manuId']],
                [
                    'name' => $item['manuName'],
                    'linkingType' => $item['linkingTargetTypes'],
                ]
            );
        }

        $this->info('Fabricantes sincronizados: '.count($manufacturers));

        return self::SUCCESS;
    }
}
