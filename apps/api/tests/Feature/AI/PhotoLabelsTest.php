<?php

declare(strict_types=1);

use App\Modules\AI\Actions\BuildLabels;
use App\Modules\AI\Actions\ChooseSuggestions;
use App\Modules\AI\Actions\LabelSet;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\CategoryForm;

/**
 * What the photo reader is asked for a category, and how its scores become suggestions (D29),
 * on the real catalogue: nothing here names a category in code.
 */
function carForm(): CategoryForm
{
    return app(AttributeRules::class)->form('cars') ?? throw new RuntimeException('no cars form');
}

/** @return list<array{label: string, score: float}> */
function ranked(string ...$pairs): array
{
    $list = [];
    foreach ($pairs as $pair) {
        [$label, $score] = explode('=', $pair);
        $list[] = ['label' => $label, 'score' => (float) $score];
    }

    return $list;
}

it('asks for the fields with a photo sentence, in English, without "Other"', function (): void {
    $sets = collect((new BuildLabels)->for(carForm()))->keyBy('field');

    expect($sets->keys()->sort()->values()->all())->toBe(['body_type', 'colour', 'vehicle_brand', 'vehicle_model']);
    $brand = $sets['vehicle_brand'];
    expect($brand->prompt)->toBe('a photo of a {} car')
        ->and($brand->labels)->toContain('Toyota', 'Nissan')
        ->and($brand->labels)->not->toContain('Other')
        ->and($brand->values['Toyota'])->toBe('toyota')
        ->and($brand->parentField)->toBeNull();
});

it('asks for a model with its brand in front, and knows the brand behind each', function (): void {
    $model = collect((new BuildLabels)->for(carForm()))->firstWhere('field', 'vehicle_model');

    expect($model->labels)->toContain('Toyota Aqua', 'Honda Vezel')
        ->and(collect($model->labels)->filter(fn (string $label) => str_contains($label, 'Other'))->all())->toBe([])
        ->and($model->values['Toyota Aqua'])->toBe('toyota_aqua')
        ->and($model->parents['Toyota Aqua'])->toBe('toyota')
        ->and($model->parentField)->toBe('vehicle_brand');
});

it('asks a machine\'s type, the one field of heavy machinery a photo can show', function (): void {
    // Brand and model of machinery are free text: a photo can only pick from a list.
    $sets = (new BuildLabels)->for(app(AttributeRules::class)->form('vehicles-machinery') ?? throw new RuntimeException);

    expect(array_map(fn (LabelSet $set): string => $set->field, $sets))->toBe(['machinery_type'])
        ->and($sets[0]->labels)->toContain('Excavator', 'Four-wheel tractor', 'Two-wheel tractor (land master)')
        ->and($sets[0]->labels)->not->toContain('Other')
        ->and($sets[0]->values['Four-wheel tractor'])->toBe('tractor_4w');
});

it('asks nothing for a category whose fields a photo cannot show', function (): void {
    expect((new BuildLabels)->for(app(AttributeRules::class)->form('land-sale') ?? throw new RuntimeException))->toBe([]);
});

it('suggests a confident model with its brand, then what follows from the model', function (): void {
    $form = carForm();
    $chosen = (new ChooseSuggestions(0.45, 0.15))->choose($form, (new BuildLabels)->for($form), [
        'vehicle_model' => ranked('Toyota Aqua=0.61', 'Toyota Vitz=0.2'),
        'vehicle_brand' => ranked('Toyota=0.3', 'Honda=0.25'),
        'colour' => ranked('White=0.9', 'Silver=0.05'),
    ], []);

    expect($chosen)->toBe([
        'colour' => ['value' => 'white', 'score' => 0.9, 'source' => 'photo'],
        'vehicle_model' => ['value' => 'toyota_aqua', 'score' => 0.61, 'source' => 'photo'],
        'vehicle_brand' => ['value' => 'toyota', 'score' => 0.61, 'source' => 'photo'],
        'fuel' => ['value' => 'hybrid', 'source' => 'implied', 'from' => 'vehicle_model'],
        'transmission' => ['value' => 'automatic', 'source' => 'implied', 'from' => 'vehicle_model'],
        'body_type' => ['value' => 'hatchback', 'source' => 'implied', 'from' => 'vehicle_model'],
    ]);
});

it('suggests nothing unsure: a low score, or one too close to the next', function (): void {
    $form = carForm();
    $chosen = (new ChooseSuggestions(0.45, 0.15))->choose($form, (new BuildLabels)->for($form), [
        'vehicle_brand' => ranked('Toyota=0.44', 'Honda=0.1'),
        'colour' => ranked('White=0.5', 'Silver=0.4'),
        'body_type' => ranked('Estate / wagon=0.7', 'Hatchback=0.1'),
    ], []);

    expect($chosen)->toBe(['body_type' => ['value' => 'estate', 'score' => 0.7, 'source' => 'photo']]);
});

it('never suggests over the seller\'s values, nor a model of another brand', function (): void {
    $form = carForm();
    $sets = (new BuildLabels)->for($form);
    $scores = [
        'vehicle_model' => ranked('Toyota Aqua=0.8', 'Toyota Vitz=0.1'),
        'colour' => ranked('Red=0.8', 'White=0.1'),
    ];

    $honda = (new ChooseSuggestions(0.45, 0.15))->choose($form, $sets, $scores, ['vehicle_brand' => 'honda', 'fuel' => 'petrol']);
    expect($honda)->toBe(['colour' => ['value' => 'red', 'score' => 0.8, 'source' => 'photo']]);

    $toyota = (new ChooseSuggestions(0.45, 0.15))->choose($form, $sets, $scores, ['vehicle_brand' => 'toyota', 'fuel' => 'petrol', 'colour' => 'blue']);
    expect(array_keys($toyota))->toBe(['vehicle_model', 'transmission', 'body_type'])
        ->and($toyota['vehicle_model']['value'])->toBe('toyota_aqua');
});

it('drops a model whose brand disagrees with the brand read on its own', function (): void {
    $form = carForm();
    $chosen = (new ChooseSuggestions(0.45, 0.15))->choose($form, (new BuildLabels)->for($form), [
        'vehicle_brand' => ranked('Honda=0.7', 'Toyota=0.1'),
        'vehicle_model' => ranked('Toyota Aqua=0.6', 'Toyota Vitz=0.1'),
    ], []);

    expect($chosen)->toBe(['vehicle_brand' => ['value' => 'honda', 'score' => 0.7, 'source' => 'photo']]);
});

it('keeps a body type read from the photos over the one the model implies', function (): void {
    $form = carForm();
    $chosen = (new ChooseSuggestions(0.45, 0.15))->choose($form, (new BuildLabels)->for($form), [
        'vehicle_model' => ranked('Toyota Aqua=0.6', 'Toyota Vitz=0.1'),
        'body_type' => ranked('Saloon / sedan=0.6', 'Hatchback=0.2'),
    ], []);

    expect($chosen['body_type'])->toBe(['value' => 'saloon', 'score' => 0.6, 'source' => 'photo'])
        ->and($chosen['fuel']['value'])->toBe('hybrid');
});

it('ignores labels it did not ask about and fields it does not know', function (): void {
    $form = carForm();
    $chosen = (new ChooseSuggestions(0.45, 0.15))->choose($form, (new BuildLabels)->for($form), [
        'vehicle_brand' => ranked('Tesla Motors=0.9', 'Toyota=0.05'),
        'mystery' => ranked('x=0.99'),
        'colour' => [],
    ], []);

    expect($chosen)->toBe([]);
});

it('suggests nothing from a photo that fits none of the sentences, though one label wins', function (): void {
    $form = carForm();
    $chooser = new ChooseSuggestions(0.45, 0.15, 0.001);
    $scores = fn (float $match): array => ['body_type' => [
        ['label' => 'Coupé', 'score' => 0.48, 'match' => $match],
        ['label' => 'Saloon / sedan', 'score' => 0.16, 'match' => $match / 4],
    ]];

    expect($chooser->choose($form, (new BuildLabels)->for($form), $scores(0.00002), []))->toBe([])
        ->and($chooser->choose($form, (new BuildLabels)->for($form), $scores(0.03), []))->toBe(['body_type' => ['value' => 'coupe', 'score' => 0.48, 'source' => 'photo']]);
});
