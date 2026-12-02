<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Party;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Empresas y usuarios de demo. Todos los datos son ficticios.
 * Credenciales solo para uso local.
 */
class DemoCompanySeeder extends Seeder
{
    public function run(): void
    {
        $austral = Company::create([
            'name' => 'Inmobiliaria Austral',
            'slug' => 'inmobiliaria-austral',
            'cuit' => '30-71234567-1',
            'address' => 'Calle de los Ejemplos 100, Ciudad Ejemplo',
            'email' => 'contacto@austral.test',
            'ai_enabled' => false,
        ]);
        User::create(['company_id' => $austral->id, 'name' => 'Laura Demo (dueña)', 'email' => 'owner@demo.test', 'password' => Hash::make('password'), 'role' => 'owner']);
        User::create(['company_id' => $austral->id, 'name' => 'Martín Demo (operador)', 'email' => 'operador@demo.test', 'password' => Hash::make('password'), 'role' => 'agent']);

        $otra = Company::create([
            'name' => 'Administración Ejemplo',
            'slug' => 'administracion-ejemplo',
            'cuit' => '30-79876543-0',
            'ai_enabled' => false,
        ]);
        User::create(['company_id' => $otra->id, 'name' => 'Owner Ejemplo', 'email' => 'owner@ejemplo.test', 'password' => Hash::make('password'), 'role' => 'owner']);

        // Datos propios de la segunda empresa (para probar el aislamiento).
        Property::create(['company_id' => $otra->id, 'type' => 'vivienda', 'address_line' => 'Pasaje Inventado 55', 'unit' => '1° A', 'city' => 'Villa Ficción', 'province' => 'Provincia Ejemplo']);
        Party::create(['company_id' => $otra->id, 'kind' => 'person', 'full_name' => 'Persona De Otra Empresa', 'document_type' => 'DNI', 'document_number' => '30111222']);
    }
}
