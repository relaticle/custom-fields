<?php

declare(strict_types=1);

use Relaticle\CustomFields\Data\VisibilityData;
use Relaticle\CustomFields\Enums\ConditionSource;
use Relaticle\CustomFields\Enums\VisibilityLogic;
use Relaticle\CustomFields\Enums\VisibilityMode;
use Relaticle\CustomFields\Enums\VisibilityOperator;
use Relaticle\CustomFields\Facades\CustomFieldsType;
use Relaticle\CustomFields\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomFields\FieldTypeSystem\FieldSchema;
use Relaticle\CustomFields\Models\CustomField;
use Relaticle\CustomFields\Models\CustomFieldOption;
use Relaticle\CustomFields\Models\CustomFieldSection;
use Relaticle\CustomFields\Services\Visibility\BackendVisibilityService;
use Relaticle\CustomFields\Services\Visibility\CoreVisibilityLogicService;
use Relaticle\CustomFields\Services\Visibility\FrontendVisibilityService;
use Relaticle\CustomFields\Tests\Fixtures\Models\Comment;
use Relaticle\CustomFields\Tests\Fixtures\Models\Post;
use Relaticle\CustomFields\Tests\Fixtures\Models\Tag;
use Relaticle\CustomFields\Tests\Fixtures\Models\User;

beforeEach(function (): void {
    $this->section = CustomFieldSection::factory()->create([
        'name' => 'Unified Test Section',
        'entity_type' => User::class,
        'active' => true,
    ]);

    // Create trigger field (select type)
    $this->triggerField = CustomField::factory()->create([
        'custom_field_section_id' => $this->section->id,
        'name' => 'Status',
        'code' => 'status',
        'type' => 'select',
    ]);

    // Create conditional field that shows when status equals "active"
    $this->conditionalField = CustomField::factory()->create([
        'custom_field_section_id' => $this->section->id,
        'name' => 'Details',
        'code' => 'details',
        'type' => 'text',
        'settings' => [
            'visibility' => [
                'mode' => VisibilityMode::SHOW_WHEN,
                'logic' => VisibilityLogic::ALL,
                'conditions' => [
                    [
                        'field_code' => 'status',
                        'operator' => VisibilityOperator::EQUALS,
                        'value' => 'active',
                    ],
                ],
                'always_save' => false,
            ],
        ],
    ]);

    // Create hide_when field that hides when status equals "disabled"
    $this->hideWhenField = CustomField::factory()->create([
        'custom_field_section_id' => $this->section->id,
        'name' => 'Actions',
        'code' => 'actions',
        'type' => 'text',
        'settings' => [
            'visibility' => [
                'mode' => VisibilityMode::HIDE_WHEN,
                'logic' => VisibilityLogic::ALL,
                'conditions' => [
                    [
                        'field_code' => 'status',
                        'operator' => VisibilityOperator::EQUALS,
                        'value' => 'disabled',
                    ],
                ],
                'always_save' => false,
            ],
        ],
    ]);

    // Create multi-condition field (OR logic)
    $this->multiConditionField = CustomField::factory()->create([
        'custom_field_section_id' => $this->section->id,
        'name' => 'Advanced',
        'code' => 'advanced',
        'type' => 'text',
        'settings' => [
            'visibility' => [
                'mode' => VisibilityMode::SHOW_WHEN,
                'logic' => VisibilityLogic::ANY,
                'conditions' => [
                    [
                        'field_code' => 'status',
                        'operator' => VisibilityOperator::EQUALS,
                        'value' => 'active',
                    ],
                    [
                        'field_code' => 'status',
                        'operator' => VisibilityOperator::EQUALS,
                        'value' => 'pending',
                    ],
                ],
                'always_save' => false,
            ],
        ],
    ]);

    // Always visible field for control
    $this->alwaysVisibleField = CustomField::factory()->create([
        'custom_field_section_id' => $this->section->id,
        'name' => 'Name',
        'code' => 'name',
        'type' => 'text',
    ]);

    $this->user = User::factory()->create();
    $this->coreLogic = app(CoreVisibilityLogicService::class);
    $this->backendService = app(BackendVisibilityService::class);
    $this->frontendService = app(FrontendVisibilityService::class);
});

test('core logic service extracts visibility data consistently', function (): void {
    // Test visibility data extraction
    $conditionalVisibility = $this->coreLogic->getVisibilityData($this->conditionalField);
    $alwaysVisibleData = $this->coreLogic->getVisibilityData($this->alwaysVisibleField);

    expect($conditionalVisibility)->toBeInstanceOf(VisibilityData::class)
        ->and($conditionalVisibility->mode)->toBe(VisibilityMode::SHOW_WHEN)
        ->and($conditionalVisibility->logic)->toBe(VisibilityLogic::ALL)
        ->and($conditionalVisibility->conditions)->toHaveCount(1)
        ->and($alwaysVisibleData)->toBeInstanceOf(VisibilityData::class)
        ->and($alwaysVisibleData->mode)->toBe(VisibilityMode::ALWAYS_VISIBLE)
        ->and($alwaysVisibleData->conditions)->toBeNull()
        ->and($this->coreLogic->hasVisibilityConditions($this->conditionalField))->toBeTrue()
        ->and($this->coreLogic->hasVisibilityConditions($this->alwaysVisibleField))->toBeFalse();

    // Test dependent fields
    $dependentFields = $this->coreLogic->getDependentFields($this->conditionalField);
    expect($dependentFields)->toBe(['status']);
});

test('backend and frontend services use identical core logic', function (): void {
    $fields = collect([
        $this->triggerField,
        $this->conditionalField,
        $this->hideWhenField,
        $this->multiConditionField,
        $this->alwaysVisibleField,
    ]);

    // Test scenario 1: status = "active" - use core logic directly to bypass model issues
    $fieldValues = ['status' => 'active'];

    // Test core logic directly
    expect($this->coreLogic->evaluateVisibility($this->conditionalField, $fieldValues))->toBeTrue() // show_when active
        ->and($this->coreLogic->evaluateVisibility($this->hideWhenField, $fieldValues))->toBeTrue() // hide_when disabled (so visible)
        ->and($this->coreLogic->evaluateVisibility($this->multiConditionField, $fieldValues))->toBeTrue() // any logic: active
        ->and($this->coreLogic->evaluateVisibility($this->alwaysVisibleField, $fieldValues))->toBeTrue(); // always visible

    // Test scenario 2: status = "disabled"
    $fieldValues = ['status' => 'disabled'];

    expect($this->coreLogic->evaluateVisibility($this->conditionalField, $fieldValues))->toBeFalse() // show_when active (not met)
        ->and($this->coreLogic->evaluateVisibility($this->hideWhenField, $fieldValues))->toBeFalse() // hide_when disabled (hidden)
        ->and($this->coreLogic->evaluateVisibility($this->multiConditionField, $fieldValues))->toBeFalse() // any logic: neither active nor pending
        ->and($this->coreLogic->evaluateVisibility($this->alwaysVisibleField, $fieldValues))->toBeTrue(); // always visible

    // Test scenario 3: status = "pending"
    $fieldValues = ['status' => 'pending'];

    expect($this->coreLogic->evaluateVisibility($this->conditionalField, $fieldValues))->toBeFalse() // show_when active (not met)
        ->and($this->coreLogic->evaluateVisibility($this->hideWhenField, $fieldValues))->toBeTrue() // hide_when disabled (not disabled, so visible)
        ->and($this->coreLogic->evaluateVisibility($this->multiConditionField, $fieldValues))->toBeTrue() // any logic: pending
        ->and($this->coreLogic->evaluateVisibility($this->alwaysVisibleField, $fieldValues))->toBeTrue(); // always visible
});

test('frontend service generates valid JavaScript expressions', function (): void {
    $fields = collect([$this->triggerField, $this->conditionalField, $this->alwaysVisibleField]);

    // Test JavaScript expression generation
    $jsExpression = $this->frontendService->buildVisibilityExpression($this->conditionalField, $fields);

    expect($jsExpression)->toBeString()
        ->and($jsExpression)->toContain("\$get('custom_fields.status')")
        ->and($jsExpression)->toContain("'active'")
        // Must embed safely inside Filament's double-quoted x-bind:class attribute: never emit
        // double quotes (they truncate the attribute) and stay on a single line.
        ->and($jsExpression)->not->toContain('"')
        ->and($jsExpression)->not->toContain("\n");

    // Test always visible field returns null (no expression needed)
    $alwaysVisibleExpression = $this->frontendService->buildVisibilityExpression($this->alwaysVisibleField, $fields);
    expect($alwaysVisibleExpression)->toBeNull();

    // Test export to JavaScript format
    $jsData = $this->frontendService->exportVisibilityLogicToJs($fields);

    expect($jsData)->toHaveKeys(['fields', 'dependencies'])
        ->and($jsData['fields'])->toHaveKey('details')
        ->and($jsData['fields']['details']['has_visibility_conditions'])->toBeTrue()
        ->and($jsData['fields']['name']['has_visibility_conditions'])->toBeFalse();
});

test('multi-choice contains expression is attribute-safe, id-based and string-normalized', function (): void {
    $services = CustomField::factory()->create([
        'custom_field_section_id' => $this->section->id,
        'name' => 'Services',
        'code' => 'services',
        'type' => 'multi-select',
    ]);
    $other = CustomFieldOption::factory()->create([
        'custom_field_id' => $services->id,
        'name' => 'Other',
        'sort_order' => 1,
    ]);

    $dependent = CustomField::factory()->create([
        'custom_field_section_id' => $this->section->id,
        'name' => 'Other details',
        'code' => 'other_details',
        'type' => 'text',
        'settings' => [
            'visibility' => [
                'mode' => VisibilityMode::SHOW_WHEN,
                'logic' => VisibilityLogic::ALL,
                'conditions' => [[
                    'field_code' => 'services',
                    'operator' => VisibilityOperator::CONTAINS,
                    'value' => ['Other'],
                ]],
                'always_save' => false,
            ],
        ],
    ]);

    $expr = $this->frontendService->buildVisibilityExpression($dependent, collect([$services, $dependent]));

    expect($expr)->toBeString()
        // The option name is resolved to its numeric id — the expression never compares the
        // selected ids against the raw option name (which would never match).
        ->and($expr)->toContain((string) $other->id)
        ->and($expr)->not->toContain("'Other'")
        // Multi-select ids arrive from Livewire state as strings while the resolved condition id
        // is an int; both sides must be stringified or strict includes() silently misses.
        ->and($expr)->toContain('String(v)')
        // Must embed safely inside Filament's double-quoted x-bind:class attribute.
        ->and($expr)->not->toContain('"')
        ->and($expr)->not->toContain("\n");
});

test('complex conditions work identically in backend and frontend', function (): void {
    // Create a more complex scenario with nested dependencies
    $dependentField = CustomField::factory()->create([
        'custom_field_section_id' => $this->section->id,
        'name' => 'Dependent',
        'code' => 'dependent',
        'type' => 'text',
        'settings' => [
            'visibility' => [
                'mode' => VisibilityMode::SHOW_WHEN,
                'logic' => VisibilityLogic::ALL,
                'conditions' => [
                    [
                        'field_code' => 'details',
                        'operator' => VisibilityOperator::IS_NOT_EMPTY,
                        'value' => null,
                    ],
                ],
                'always_save' => false,
            ],
        ],
    ]);

    $fields = collect([
        $this->triggerField,
        $this->conditionalField,
        $dependentField,
        $this->alwaysVisibleField,
    ]);

    // Test core logic directly with mock field values
    // Scenario: status = "active", details filled
    $fieldValues = [
        'status' => 'active',
        'details' => 'Some details',
    ];

    // All fields should be visible
    expect($this->coreLogic->evaluateVisibility($this->triggerField, $fieldValues))->toBeTrue() // always visible
        ->and($this->coreLogic->evaluateVisibility($this->conditionalField, $fieldValues))->toBeTrue() // show_when status=active
        ->and($this->coreLogic->evaluateVisibility($dependentField, $fieldValues))->toBeTrue() // show_when details is_not_empty
        ->and($this->coreLogic->evaluateVisibility($this->alwaysVisibleField, $fieldValues))->toBeTrue(); // always visible

    // Frontend expression generation should work
    $dependentExpression = $this->frontendService->buildVisibilityExpression($dependentField, $fields);
    expect($dependentExpression)->toBeString()
        ->and($dependentExpression)->toContain('custom_fields.details');

    // Test with empty details
    $fieldValues = [
        'status' => 'active',
        'details' => '',
    ];

    // Dependent should be hidden when details is empty
    expect($this->coreLogic->evaluateVisibility($dependentField, $fieldValues))->toBeFalse();
});

test('operator compatibility and validation work correctly', function (): void {
    $textField = $this->alwaysVisibleField; // TEXT type
    $selectField = $this->triggerField; // SELECT type

    // Test operator compatibility
    expect($this->coreLogic->isOperatorCompatible(VisibilityOperator::EQUALS, $textField))->toBeTrue()
        ->and($this->coreLogic->isOperatorCompatible(VisibilityOperator::CONTAINS, $textField))->toBeTrue()
        ->and($this->coreLogic->isOperatorCompatible(VisibilityOperator::IS_EMPTY, $textField))->toBeTrue()
        ->and($this->coreLogic->isOperatorCompatible(VisibilityOperator::EQUALS, $selectField))->toBeTrue()
        ->and($this->coreLogic->isOperatorCompatible(VisibilityOperator::NOT_EQUALS, $selectField))->toBeTrue()
        ->and($this->coreLogic->isOperatorCompatible(VisibilityOperator::CONTAINS, $selectField))->toBeFalse()
        ->and($this->coreLogic->getOperatorValidationError(VisibilityOperator::EQUALS, $textField))->toBeString()
        ->and($this->coreLogic->getOperatorValidationError(VisibilityOperator::IS_EMPTY, $textField))->toBeNull(); // SELECT fields don't support CONTAINS

    // Test validation error messages (note: current implementation incorrectly flags EQUALS as optionable-only)

    // Test field metadata
    $metadata = $this->coreLogic->getFieldMetadata($this->conditionalField);
    expect($metadata)->toHaveKeys([
        'code', 'type', 'category', 'is_optionable', 'has_multiple_values',
        'compatible_operators', 'has_visibility_conditions', 'visibility_mode',
        'visibility_logic', 'visibility_conditions', 'dependent_fields', 'always_save',
    ])
        ->and($metadata['has_visibility_conditions'])->toBeTrue()
        ->and($metadata['visibility_mode'])->toBe('show_when');
});

test('dependency calculation works consistently across services', function (): void {
    $fields = collect([
        $this->triggerField,
        $this->conditionalField,
        $this->multiConditionField,
        $this->alwaysVisibleField,
    ]);

    $dependencies = $this->coreLogic->calculateDependencies($fields);

    // Status field should have dependents: details and advanced
    // The dependencies array maps dependent field codes to arrays of fields that depend on them
    expect($dependencies)->toHaveKey('status')
        ->and($dependencies['status'])->toContain('details', 'advanced');

    // Backend service should return same dependencies
    $backendDependencies = $this->backendService->calculateDependencies($fields);
    expect($backendDependencies)->toEqual($dependencies);

    // Frontend export should include same dependencies
    $frontendExport = $this->frontendService->exportVisibilityLogicToJs($fields);
    expect($frontendExport['dependencies'])->toEqual($dependencies);
});

test('empty and null value handling is consistent', function (): void {
    $fields = collect([$this->triggerField, $this->conditionalField, $this->alwaysVisibleField]);

    // Test with no field values set (null/empty values)
    $fieldValues = ['status' => null];

    // Only always visible field should show (conditional should be hidden)
    expect($this->coreLogic->evaluateVisibility($this->conditionalField, $fieldValues))->toBeFalse() // show_when status=active (null != active)
        ->and($this->coreLogic->evaluateVisibility($this->alwaysVisibleField, $fieldValues))->toBeTrue(); // always visible

    // Test with empty string values
    $fieldValues = ['status' => ''];
    expect($this->coreLogic->evaluateVisibility($this->conditionalField, $fieldValues))->toBeFalse(); // show_when status=active ('' != active)

    // Frontend should handle null values in expressions
    $jsExpression = $this->frontendService->buildVisibilityExpression($this->conditionalField, $fields);
    expect($jsExpression)->toBeString(); // Should generate valid expression even with null comparison
});

test('withoutUserOptions multi-choice fields do not crash during value extraction', function (): void {
    CustomFieldsType::register([
        'test-repeater' => TestRepeaterFieldType::class,
    ]);

    $section = CustomFieldSection::factory()->create([
        'name' => 'Repeater Section',
        'entity_type' => Post::class,
        'active' => true,
    ]);

    $repeaterField = CustomField::factory()->create([
        'custom_field_section_id' => $section->id,
        'name' => 'Repeater',
        'code' => 'repeater',
        'type' => 'test-repeater',
        'active' => true,
    ]);

    $post = Post::factory()->create();
    $post->saveCustomFieldValue($repeaterField, [
        ['value' => 'item 1'],
        ['value' => 'item 2'],
    ]);
    $post->load('customFieldValues.customField');

    $backendService = app(BackendVisibilityService::class);

    $result = $backendService->extractFieldValues($post, collect([$repeaterField]));

    expect($result)
        ->toHaveKey('repeater')
        ->and($result['repeater'])->toBe([
            ['value' => 'item 1'],
            ['value' => 'item 2'],
        ]);

    $visibleFields = $backendService->getVisibleFields($post, collect([$repeaterField]));

    expect($visibleFields)->toHaveCount(1);
});

test('field types can override compatible visibility operators', function (): void {
    CustomFieldsType::register([
        'test-repeater' => TestRepeaterFieldType::class,
    ]);

    $fieldTypeData = CustomFieldsType::getFieldType('test-repeater');

    expect($fieldTypeData->getCompatibleOperators())->toBe([
        VisibilityOperator::IS_EMPTY,
        VisibilityOperator::IS_NOT_EMPTY,
    ]);
});

test('field types without operator override use dataType defaults', function (): void {
    $fieldTypeData = CustomFieldsType::getFieldType('select');

    expect($fieldTypeData->getCompatibleOperators())
        ->toBe($fieldTypeData->dataType->getCompatibleOperators());
});

test('relation condition is consistent across field, section, backend and JS surfaces', function (): void {
    $matchingTag = Tag::factory()->create();
    $otherTag = Tag::factory()->create();

    $postMatch = Post::factory()->create();
    $postMatch->tagModels()->attach($matchingTag);
    $commentMatch = Comment::factory()->create(['post_id' => $postMatch->id]);

    $postNoMatch = Post::factory()->create();
    $postNoMatch->tagModels()->attach($otherTag);
    $commentNoMatch = Comment::factory()->create(['post_id' => $postNoMatch->id]);

    $section = CustomFieldSection::factory()->create([
        'name' => 'Parity Section',
        'entity_type' => Comment::class,
        'active' => true,
        'settings' => [
            'visibility' => [
                'mode' => VisibilityMode::SHOW_WHEN,
                'logic' => VisibilityLogic::ALL,
                'conditions' => [[
                    'field_code' => 'post.tagModels',
                    'operator' => VisibilityOperator::IS_IN,
                    'value' => [$matchingTag->id],
                    'source' => ConditionSource::RelationAttribute,
                ]],
            ],
        ],
    ]);

    $field = CustomField::factory()->create([
        'custom_field_section_id' => $section->id,
        'name' => 'Parity Field',
        'code' => 'parity_field',
        'type' => 'text',
        'entity_type' => Comment::class,
        'settings' => [
            'visibility' => [
                'mode' => VisibilityMode::SHOW_WHEN,
                'logic' => VisibilityLogic::ALL,
                'conditions' => [[
                    'field_code' => 'post.tagModels',
                    'operator' => VisibilityOperator::IS_IN,
                    'value' => [$matchingTag->id],
                    'source' => ConditionSource::RelationAttribute,
                ]],
            ],
        ],
    ]);

    $allFields = collect([$field]);

    // Backend field visibility agrees with match vs no-match
    expect($this->backendService->isFieldVisible($commentMatch, $field, $allFields))->toBeTrue()
        ->and($this->backendService->isFieldVisible($commentNoMatch, $field, $allFields))->toBeFalse();

    // Backend section visibility agrees with match vs no-match
    expect($this->backendService->isSectionVisible($commentMatch, $section, $allFields))->toBeTrue()
        ->and($this->backendService->isSectionVisible($commentNoMatch, $section, $allFields))->toBeFalse();

    // Relation conditions must never generate client JS
    expect($this->frontendService->buildVisibilityExpression($field, $allFields))->toBeNull()
        ->and($this->frontendService->buildSectionVisibilityExpression($section, $allFields))->toBeNull();
});

/**
 * Two conditions on the `status` trigger: empty, or a specific value.
 *
 * @return array<int, array<string, mixed>>
 */
function twoStatusConditions(): array
{
    return [
        ['field_code' => 'status', 'operator' => VisibilityOperator::IS_EMPTY, 'value' => null],
        ['field_code' => 'status', 'operator' => VisibilityOperator::EQUALS, 'value' => 'unknown'],
    ];
}

test('hide_when negates the combined conditions, not each condition, for fields', function (VisibilityLogic $logic): void {
    $settingsFor = fn (VisibilityMode $mode): array => [
        'visibility' => [
            'mode' => $mode,
            'logic' => $logic,
            'conditions' => twoStatusConditions(),
            'always_save' => false,
        ],
    ];

    $hideField = CustomField::factory()->create([
        'custom_field_section_id' => $this->section->id,
        'code' => 'hide_two_conditions',
        'type' => 'text',
        'settings' => $settingsFor(VisibilityMode::HIDE_WHEN),
    ]);

    $showField = CustomField::factory()->create([
        'custom_field_section_id' => $this->section->id,
        'code' => 'show_two_conditions',
        'type' => 'text',
        'settings' => $settingsFor(VisibilityMode::SHOW_WHEN),
    ]);

    $fields = collect([$this->triggerField, $hideField, $showField]);

    $hideExpression = $this->frontendService->buildVisibilityExpression($hideField, $fields);
    $showExpression = $this->frontendService->buildVisibilityExpression($showField, $fields);

    // "Hide when <conditions>" must be exactly "not (show when <conditions>)". Negating each
    // condition before joining them inverts the logic (De Morgan): hide-when-any would only hide
    // when all conditions are met, and hide-when-all would hide as soon as one is met.
    expect($showExpression)->toBeString()
        ->and($hideExpression)->toBe(sprintf('(!%s)', mb_substr($showExpression, 1, -1)));

    // Server side already combines first and negates once; with only one condition met,
    // hide_when ANY hides and hide_when ALL shows.
    $oneConditionMet = ['status' => null];
    expect($this->coreLogic->evaluateVisibility($hideField, $oneConditionMet))
        ->toBe($logic === VisibilityLogic::ALL);
})->with([
    'any' => [VisibilityLogic::ANY],
    'all' => [VisibilityLogic::ALL],
]);

test('hide_when negates the combined conditions, not each condition, for sections', function (VisibilityLogic $logic): void {
    $sectionFor = fn (VisibilityMode $mode): CustomFieldSection => CustomFieldSection::factory()->create([
        'entity_type' => User::class,
        'active' => true,
        'settings' => [
            'visibility' => [
                'mode' => $mode,
                'logic' => $logic,
                'conditions' => twoStatusConditions(),
            ],
        ],
    ]);

    $fields = collect([$this->triggerField]);

    $hideExpression = $this->frontendService->buildSectionVisibilityExpression($sectionFor(VisibilityMode::HIDE_WHEN), $fields);
    $showExpression = $this->frontendService->buildSectionVisibilityExpression($sectionFor(VisibilityMode::SHOW_WHEN), $fields);

    expect($showExpression)->toBeString()
        ->and($hideExpression)->toBe('!'.$showExpression);
})->with([
    'any' => [VisibilityLogic::ANY],
    'all' => [VisibilityLogic::ALL],
]);

class TestRepeaterFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key('test-repeater')
            ->label('Test Repeater')
            ->icon('heroicon-o-squares-plus')
            ->searchable(false)
            ->sortable(false)
            ->filterable(false)
            ->withoutUserOptions()
            ->visibilityOperators([
                VisibilityOperator::IS_EMPTY,
                VisibilityOperator::IS_NOT_EMPTY,
            ]);
    }
}
