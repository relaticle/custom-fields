<?php

declare(strict_types=1);

use Relaticle\CustomFields\Livewire\ManageFieldsTable;
use Relaticle\CustomFields\Models\CustomField;
use Relaticle\CustomFields\Models\CustomFieldSection;
use Relaticle\CustomFields\Tests\Fixtures\Models\User;

beforeEach(function (): void {
    $this->actingAs(User::factory()->create());

    $this->section = CustomFieldSection::factory()->forEntityType(User::class)->create();
});

it('shows a field as required only when its required rule is switched on', function (bool $required, bool $shown): void {
    CustomField::factory()->ofType('text')->withValidation(['required' => $required])->create([
        'custom_field_section_id' => $this->section->getKey(),
        'entity_type' => User::class,
    ]);

    $table = livewire(ManageFieldsTable::class, ['entityType' => User::class]);

    $shown
        ? $table->assertSeeText(__('custom-fields::custom-fields.common.required'))
        : $table->assertDontSeeText(__('custom-fields::custom-fields.common.required'));
})->with([
    'switched on' => [true, true],
    'switched off' => [false, false],
]);
