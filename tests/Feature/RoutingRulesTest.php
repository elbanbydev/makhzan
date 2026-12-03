<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Makhzan\Models\MakhzanRoutingRule;
use Makhzan\Services\FileStoreService;
use Makhzan\Services\RuleService;
use Makhzan\Services\SpaceService;

function storeCat(string $contents, string $category)
{
    return app(FileStoreService::class)->store(streamOf($contents), 'c.txt', null, $category);
}

it('routes a category to the rule space', function () {
    $default = makeLocalSpace('Default', 10);
    $images = makeLocalSpace('Images', 20);
    app(RuleService::class)->create(['name' => 'Images rule', 'category' => 'image', 'makhzan_space_id' => $images->id]);

    $file = storeCat('an-image', 'image');
    expect($file->locations()->first()->makhzan_space_id)->toBe($images->id);

    $other = storeCat('a-doc', 'document');
    expect($other->locations()->first()->makhzan_space_id)->toBe($default->id);
});

it('honors rule size ranges', function () {
    $small = makeLocalSpace('Small', 10);
    $big = makeLocalSpace('Big', 20);
    app(RuleService::class)->create(['name' => 'Big files', 'category' => 'any', 'min_size' => 100, 'makhzan_space_id' => $big->id]);

    expect(storeCat(str_repeat('a', 50), 'general')->locations()->first()->makhzan_space_id)->toBe($small->id);
    expect(storeCat(str_repeat('b', 150), 'general')->locations()->first()->makhzan_space_id)->toBe($big->id);
});

it('evaluates rules by priority and falls through broken ones', function () {
    $a = makeLocalSpace('RuleA', 50);
    $b = makeLocalSpace('RuleB', 60);
    $c = makeLocalSpace('RuleC', 70);
    $rules = app(RuleService::class);
    $rules->create(['name' => 'to A', 'category' => 'x', 'priority' => 1, 'makhzan_space_id' => $a->id]);
    $rules->create(['name' => 'to B', 'category' => 'x', 'priority' => 2, 'makhzan_space_id' => $b->id]);

    expect(storeCat('one', 'x')->locations()->first()->makhzan_space_id)->toBe($a->id);

    // Break A: credential change invalidates its check, so the rule falls through to B.
    app(SpaceService::class)->update($a, 'RuleA', ['root' => 'changed']);
    expect(storeCat('two', 'x')->locations()->first()->makhzan_space_id)->toBe($b->id);

    // Break B too: rules exhausted, plain fill order takes C.
    app(SpaceService::class)->update($b, 'RuleB', ['root' => 'changed']);
    expect(storeCat('three', 'x')->locations()->first()->makhzan_space_id)->toBe($c->id);
});

it('ignores inactive rules and uses the rule mirror', function () {
    $main = makeLocalSpace('RuleMain', 10);
    $mirror = makeLocalSpace('RuleMirror', 20);
    $rules = app(RuleService::class);
    $rule = $rules->create(['name' => 'mirrored', 'category' => 'vip', 'makhzan_space_id' => $main->id, 'mirror_space_id' => $mirror->id]);

    $file = storeCat('vip-bytes', 'vip');
    expect($file->locations()->count())->toBe(2)
        ->and($file->locations()->where('makhzan_space_id', $mirror->id)->first()->role->value)->toBe('mirror');

    $rules->update($rule, ['is_active' => false]);
    $file2 = storeCat('vip-bytes-2', 'vip');
    expect($file2->locations()->first()->makhzan_space_id)->toBe($main->id) // plain fill order
        ->and($file2->locations()->count())->toBe(1); // no space mirror set
});

it('validates rule input', function () {
    $rules = app(RuleService::class);
    $space = makeLocalSpace('VR', 10);

    $bad = [
        [['name' => 'x', 'makhzan_space_id' => $space->id], 'name'],
        [['name' => 'ok', 'category' => 'not allowed!', 'makhzan_space_id' => $space->id], 'category'],
        [['name' => 'ok', 'min_size' => 100, 'max_size' => 10, 'makhzan_space_id' => $space->id], 'max_size'],
        [['name' => 'ok', 'makhzan_space_id' => 999999], 'makhzan_space_id'],
        [['name' => 'ok', 'makhzan_space_id' => $space->id, 'mirror_space_id' => $space->id], 'mirror_space_id'],
    ];
    foreach ($bad as [$data, $key]) {
        try {
            $rules->create($data);
            $this->fail("expected ValidationException for $key");
        } catch (ValidationException $e) {
            expect($e->errors())->toHaveKey($key);
        }
    }
});

it('keeps existing values on partial update', function () {
    $space = makeLocalSpace('PU', 10);
    $rules = app(RuleService::class);
    $rule = $rules->create(['name' => 'original', 'category' => 'docs', 'priority' => 5, 'makhzan_space_id' => $space->id]);

    $updated = $rules->update($rule, ['name' => 'renamed']);
    expect($updated->category)->toBe('docs')
        ->and($updated->priority)->toBe(5)
        ->and($updated->makhzan_space_id)->toBe($space->id);

    $rules->delete($updated);
    expect(MakhzanRoutingRule::find($rule->id))->toBeNull()
        ->and(MakhzanRoutingRule::withTrashed()->find($rule->id))->not->toBeNull();
});
