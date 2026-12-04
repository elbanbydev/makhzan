<?php

declare(strict_types=1);

namespace Storely\Services;

use Illuminate\Validation\ValidationException;
use Storely\Models\StorelyRoutingRule;
use Storely\Models\StorelySpace;

/** CRUD and validation for routing rules. */
class RuleService
{
    /**
     * @param  array{name?: mixed, priority?: mixed, category?: mixed, min_size?: mixed, max_size?: mixed, storely_space_id?: mixed, mirror_space_id?: mixed, is_active?: mixed}  $data
     */
    public function create(array $data): StorelyRoutingRule
    {
        $rule = new StorelyRoutingRule;
        $rule->forceFill($this->validated($data))->save();

        return $rule;
    }

    /**
     * @param  array{name?: mixed, priority?: mixed, category?: mixed, min_size?: mixed, max_size?: mixed, storely_space_id?: mixed, mirror_space_id?: mixed, is_active?: mixed}  $data
     */
    public function update(StorelyRoutingRule $rule, array $data): StorelyRoutingRule
    {
        $rule->forceFill($this->validated($data, $rule))->save();

        return $rule;
    }

    public function delete(StorelyRoutingRule $rule): void
    {
        $rule->delete();
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function validated(array $d, ?StorelyRoutingRule $existing = null): array
    {
        /** @var array<string, mixed> $cur current values used as fallbacks on update */
        $cur = $existing === null ? [] : $existing->only([
            'name', 'priority', 'category', 'min_size', 'max_size', 'storely_space_id', 'mirror_space_id', 'is_active',
        ]);
        $pick = fn (string $key, mixed $default): mixed => array_key_exists($key, $d) ? $d[$key] : ($cur[$key] ?? $default);

        $name = trim((string) $pick('name', ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            throw ValidationException::withMessages(['name' => 'The rule name must be between 2 and 100 characters.']);
        }
        $category = trim((string) $pick('category', StorelyRoutingRule::ANY));
        if ($category === '' || mb_strlen($category) > 50 || ! preg_match('/^[A-Za-z0-9_-]+$/', $category)) {
            throw ValidationException::withMessages(['category' => 'The category may only contain letters, numbers, dashes and underscores (max 50).']);
        }
        $curMin = $cur['min_size'] ?? null;
        $curMax = $cur['max_size'] ?? null;
        $min = $this->size($d['min_size'] ?? null, $curMin === null ? null : (int) $curMin);
        $max = $this->size($d['max_size'] ?? null, $curMax === null ? null : (int) $curMax);
        if (($min !== null && $min < 0) || ($max !== null && $max < 1) || ($min !== null && $max !== null && $min > $max)) {
            throw ValidationException::withMessages(['max_size' => 'The size range is invalid.']);
        }
        $spaceId = (int) $pick('storely_space_id', 0);
        if (StorelySpace::find($spaceId) === null) {
            throw ValidationException::withMessages(['storely_space_id' => 'Choose a space.']);
        }
        $mirrorRaw = $pick('mirror_space_id', null);
        $mirrorId = $mirrorRaw === null || $mirrorRaw === '' || (int) $mirrorRaw === 0 ? null : (int) $mirrorRaw;
        if ($mirrorId !== null && ($mirrorId === $spaceId || StorelySpace::find($mirrorId) === null)) {
            throw ValidationException::withMessages(['mirror_space_id' => 'The mirror must be a different, existing space.']);
        }

        return [
            'name' => $name,
            'priority' => max(1, min(65000, (int) $pick('priority', 100))),
            'category' => $category,
            'min_size' => $min,
            'max_size' => $max,
            'storely_space_id' => $spaceId,
            'mirror_space_id' => $mirrorId,
            'is_active' => (bool) $pick('is_active', true),
        ];
    }

    private function size(mixed $value, ?int $existing): ?int
    {
        if ($value === null || $value === '') {
            return $existing;
        }
        if (! is_numeric($value)) {
            throw ValidationException::withMessages(['size' => 'The size must be a number of bytes.']);
        }

        return (int) $value;
    }
}
