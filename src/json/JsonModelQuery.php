<?php

namespace santilin\churros\json;

/**
 * Query-like wrapper around an in-memory array of JsonModel instances, used by
 * JsonModel::loadRelatedModels() for HasMany relations so they can be filtered/ordered
 * and passed through ModelTrait::applyScopes() much like a yii\db\ActiveQuery.
 *
 * Implements IteratorAggregate/Countable/ArrayAccess so existing code that treats a
 * hasMany relation as a plain array (foreach, count(), $rel[0]...) keeps working.
 */
class JsonModelQuery implements \IteratorAggregate, \Countable, \ArrayAccess
{
    /** @var array<int, JsonModel> */
    protected array $models;
    protected string $modelClass;
    /** @var mixed read by ModelTrait::applyScopes() */
    public $orderBy = null;

    public function __construct(array $models, string $modelClass = '')
    {
        $this->models = array_values($models);
        $this->modelClass = $modelClass;
    }

    public function andWhere(array $condition): static
    {
        $this->models = array_values(array_filter($this->models, function ($model) use ($condition) {
            foreach ($condition as $field => $value) {
                $actual = $model->{$field};
                if (is_array($value)) {
                    if (!in_array($actual, $value, false)) {
                        return false;
                    }
                } elseif ($actual != $value) {
                    return false;
                }
            }
            return true;
        }));
        return $this;
    }

    public function orderBy($columns): static
    {
        $this->orderBy = $columns;
        $columns = is_array($columns) ? $columns : [$columns => SORT_ASC];
        usort($this->models, function ($a, $b) use ($columns) {
            foreach ($columns as $field => $direction) {
                $av = $a->{$field};
                $bv = $b->{$field};
                $cmp = $av <=> $bv;
                if ($cmp !== 0) {
                    return $direction === SORT_DESC ? -$cmp : $cmp;
                }
            }
            return 0;
        });
        return $this;
    }

    public function defaultOrder(): self
    {
        return $this;
    }

    public function all(): array
    {
        return $this->models;
    }

    public function one(): ?JsonModel
    {
        return $this->models[0] ?? null;
    }

    public function count(): int
    {
        return count($this->models);
    }

    public function __call($name, $args)
    {
        $scope_method = 'scope' . ucfirst($name);
        if ($this->modelClass && method_exists($this->modelClass, $scope_method)) {
            return call_user_func_array([$this->modelClass, $scope_method], array_merge([$this], $args));
        }
        throw new \BadMethodCallException("Calling unknown method: " . static::class . "::$name()");
    }

    public function getIterator(): \Iterator
    {
        return new \ArrayIterator($this->models);
    }

    public function offsetExists($offset): bool
    {
        return isset($this->models[$offset]);
    }

    public function offsetGet($offset): mixed
    {
        return $this->models[$offset] ?? null;
    }

    public function offsetSet($offset, $value): void
    {
        if ($offset === null) {
            $this->models[] = $value;
        } else {
            $this->models[$offset] = $value;
        }
    }

    public function offsetUnset($offset): void
    {
        unset($this->models[$offset]);
    }
} // class
