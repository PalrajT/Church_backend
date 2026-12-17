<?php

namespace Tests\Unit;

use App\Enums\SacramentType;
use App\Models\Child\Child;
use App\Models\Settings\FormOptionMaster;
use Tests\TestCase;

class SacramentTypeTest extends TestCase
{
    public function test_enum_id_and_code_mappings(): void
    {
        $this->assertSame(1, SacramentType::FirstHolyCommunion->id());
        $this->assertSame(2, SacramentType::Confirmation->id());
        $this->assertSame(3, SacramentType::Baptism->id());

        $this->assertSame('FHC', SacramentType::FirstHolyCommunion->shortName());
        $this->assertSame('Conf', SacramentType::Confirmation->shortName());
    }

    public function test_resolve_by_numeric_or_string(): void
    {
        $this->assertSame(SacramentType::FirstHolyCommunion, SacramentType::resolve(1));
        $this->assertSame(SacramentType::FirstHolyCommunion, SacramentType::resolve('1'));
        $this->assertSame(SacramentType::FirstHolyCommunion, SacramentType::resolve('fhc'));
        $this->assertSame(SacramentType::FirstHolyCommunion, SacramentType::resolve('First Holy Communion'));

        $this->assertSame(SacramentType::Confirmation, SacramentType::resolve(2));
        $this->assertSame(SacramentType::Confirmation, SacramentType::resolve('2'));
        $this->assertSame(SacramentType::Confirmation, SacramentType::resolve('conf'));
        $this->assertSame(SacramentType::Confirmation, SacramentType::resolve('Confirmation'));

        $this->assertSame(SacramentType::Baptism, SacramentType::resolve(3));
        $this->assertSame(SacramentType::Baptism, SacramentType::resolve('3'));
        $this->assertSame(SacramentType::Baptism, SacramentType::resolve('baptism'));
    }

    public function test_resolve_name(): void
    {
        $this->assertSame('First Holy Communion', SacramentType::resolveName(1));
        $this->assertSame('First Holy Communion', SacramentType::resolveName('1'));
        $this->assertSame('Confirmation', SacramentType::resolveName(2));
        $this->assertSame('Confirmation', SacramentType::resolveName('2'));
        $this->assertSame('Baptism', SacramentType::resolveName(3));
        $this->assertNull(SacramentType::resolveName(99));
        $this->assertSame('Custom Default', SacramentType::resolveName(99, 'Custom Default'));
    }

    public function test_options_structure(): void
    {
        $options = SacramentType::options();
        $this->assertCount(3, $options);
        $this->assertSame(1, $options[0]['id']);
        $this->assertSame('First Holy Communion', $options[0]['name']);
        $this->assertSame(2, $options[1]['id']);
        $this->assertSame('Confirmation', $options[1]['name']);
    }

    public function test_child_model_sacrament_type_accessor_resolves_numbers(): void
    {
        $child = new Child();
        $child->sacrament_type = 1;
        $this->assertSame('First Holy Communion', $child->sacrament_type);

        $child->sacrament_type = 2;
        $this->assertSame('Confirmation', $child->sacrament_type);
    }

    public function test_form_option_master_sacrament_name_attribute(): void
    {
        $option = new FormOptionMaster();
        $option->sacrament = 1;
        $this->assertSame('First Holy Communion', $option->sacrament_name);

        $option->sacrament = 2;
        $this->assertSame('Confirmation', $option->sacrament_name);

        // Test mutator auto-resolving string name to integer ID (like legacy church_michael)
        $option->sacrament = 'Confirmation';
        $this->assertSame(2, $option->getAttributes()['sacrament']);

        $option->sacrament = 'First Holy Communion';
        $this->assertSame(1, $option->getAttributes()['sacrament']);
    }
}
