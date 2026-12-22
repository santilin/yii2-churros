<?php

namespace santilin\churros\models;

use Yii;
use yii\db\{ActiveRecord,ActiveQuery};
use yii\base\InvalidConfigException;
use yii\helpers\{ArrayHelper,Html,Url};
use santilin\churros\helpers\AppHelper;

/**
 * Parte de ModelInfoTrait más íntimamente ligada a ActiveRecord (getDb(), find(),
 * getAttributes(), beforeSave()/afterSave(), relaciones AR reales, etc.). La usa
 * ChurrosModel por herencia, y cualquier modelo con `base_model_class` explícito
 * (que no puede extender ChurrosModel) la sigue aplicando directamente, igual que
 * antes hacía con ModelInfoTrait completo.
 */
trait ModelActiveRecordTrait
{
	static public function bareTableName()
	{
		// static:: (no self::): este trait puede estar compuesto en ChurrosModel
		// en vez de en la propia clase hoja, y self:: se ligaría a ChurrosModel,
		// que no declara tableName() ni $relations.
		return strtr( static::tableName(), [ '{' => '', '}' => '', '%' => '' ] );
	}

	public function relatedRecordDescs(array $relations, ?string $format = null, int $max_len = 0): array
	{
		return [
			$this->getPrimaryKey() => [
				$this->recordDesc($format, $max_len),
				$this->recRelatedRecordDescs($relations, $this, 0, $format, $max_len)
			]
		];
	}

	public function recRelatedRecordDescs(array $relations, $model, int $level, ?string $format=null, int $max_len = 0): array
	{
		$ret = [];
		if ($level < count($relations)) {
			$relation = $relations[$level++];
			$relrecs = $model->$relation;
			if ($relrecs != null) {
				foreach ( $relrecs as $related_record) {
					$ret[$related_record->getPrimaryKey()] = [
						$related_record->recordDesc($format, $max_len),
						$related_record->recRelatedRecordDescs($relations, $related_record, $level, $format, $max_len)
					];
				}
			}
		}
		return $ret;
	}

	/**
	 * With $format = false, only the url is returned
	 */
	public function linkToMe(string|bool $format = 'long', string $action = 'view', bool $global = false, ?string $base_route = null): string
	{
		if ($base_route === null) {
			$base_route = Yii::$app->module?->id;
			if ($base_route) {
				$base_route .= '/';
			}
		}
		$link = $base_route . static::getModelInfo('controller_name') . "/$action";
		if (Yii::$app->controller === null) {
			return $format === false ? '' : $this->recordDesc($format, 0);
		}
		if ($format == false) {
			return Url::to(array_merge([$link], $this->getPrimaryKey(true)), $global);
		} else {
			return \yii\helpers\Html::a($this->recordDesc($format, 0),
				Url::to(array_merge([$link], $this->getPrimaryKey(true)),$global));
		}
	}

	public function increment(string $fldname, string $increment, array $conds = [], bool $usegaps = true): string
	{
		if ($increment == '') {
			$increment = "+1";
		} else if ($increment[0] != '+') {
			$increment = "+$increment";
		}
		$query = static::find()->select("MAX([[$fldname]])");
		$fldvalue = $this->$fldname??'';
		if (!empty($conds)) {
			$query->andwhere($conds);
		}
		$base = '';
		if (preg_match('#^(.*?)(\d+)$#', $fldvalue, $matches)) {
			$base = $matches[1];
			$query->andWhere([ 'LIKE', $fldname, $base ]);
			if ($usegaps) {
				$query->andWhere( [ "NOT IN", "CAST([[$fldname]] AS SIGNED) $increment",
					static::find()->select("[[$fldname]]") ] );
			}
		} else { // Alfanumérico
		}
//     try {
		$val = $query->scalar();
		if ($val === null) {
			if ($base != '') {
				return $fldvalue;
			}
		}
        $fval =  AppHelper::incrStr($val??0, $increment);
        return $fval;
//     } catch( dbError &e) { // sqlite3
//         if (e.getNumber() == 1137) { // ERROR 1137 (HY000): Can't reopen table:
//             sql = "SELECT MAX(" + nameToSQL( fldname ) + ")";
//             sql+= " FROM " + nameToSQL( tablename );
//             if (!conds.isEmpty() )
//                 sql+=" WHERE (" + conds + ")";
//             return selectInt( sql ) + 1;
//         } else throw;
//     }
    }

	public function saveOrFail(bool $runValidations = true)
	{
		if (!$this->save($runValidations)) {
			throw new \Exception("Save " . static::getModelInfo('title') . ': ' . print_r($this->getErrors(), true) );
		}
	}

	/**
	 * Upsert (INSERT on duplicate keys UPDATE)
	 * https://github.com/yiisoft/active-record/issues/74
	 *
	 * @param boolean $runValidation
	 * @param array $attributes
	 * @return boolean
	 */
	public function upsert($runValidation = true, $attributes = null)
	{
		if ($runValidation) {
			// reset isNewRecord to pass "unique" attribute validator because of upsert
			$this->setIsNewRecord(false);
			if (!$this->validate($attributes)) {
				\Yii::info('Model not inserted due to validation error.', __METHOD__);
				return false;
			}
		}

		if (!$this->isTransactional(self::OP_INSERT)) {
			return $this->upsertInternal($attributes);
		}

		$transaction = static::getDb()->beginTransaction();
		try {
			$result = $this->upsertInternal($attributes);
			if ($result === false) {
				$transaction->rollBack();
			} else {
				$transaction->commit();
			}

			return $result;
		} catch (\Exception $e) {
			$transaction->rollBack();
			throw $e;
		} catch (\Throwable $e) {
			$transaction->rollBack();
			throw $e;
		}
	}

	/**
	 * Insert or update record.
	 *
	 * @param array $attributes
	 * @return boolean
	 */
	protected function upsertInternal($attributes = null)
	{
		if (!$this->beforeSave(true)) {
			return false;
		}

		// attributes for INSERT
		$insertValues = $this->getAttributes($attributes);

		// attributes for UPDATE exclude primaryKey
		$updateValues = array_slice($insertValues, 0);
		foreach (static::getDb()->getTableSchema(static::tableName())->primaryKey as $key) {
			unset($updateValues[$key]);
		}

		// process update/insert
		if (static::getDb()->createCommand()->upsert(static::tableName(), $insertValues, $updateValues ?: false)->execute() === false) {
			return false;
		}

		// set isNewRecord as false
		$this->setOldAttributes($insertValues);

		// call handlers
		$this->afterSave(true, array_fill_keys(array_keys($insertValues), null));

		return true;
	}

	public function addErrorFromException(\Throwable $e, ?string $error_key = null)
	{
		$message = $e->getMessage();
		$devel_info = YII_ENV_PROD ? '' : "\n<devel>$message</devel>";
		$error = Yii::t("churros", "Data was not saved in order to maintain the database integrity.");
		$error_data = [ 'offending' => '' ];
		if (get_class($e) === 'yii\db\IntegrityException') {
			switch (intval($e->getCode())) {
				case 23000:
					if (preg_match('/UNIQUE constraint failed:\s*(.*)/i', $message, $matches)) {
						$error_key = 'duplicated';
						$error = "The '{offending}' data is duplicated";
						$error_data = [ 'offending' => $matches[1] ];
					} elseif (preg_match("/1062 Duplicate entry '(.*)' for key '(.*)'/i", $message, $matches)) {
						$error_key = 'duplicated';
						$error = "The '{offending}' data is duplicated";
						$error_data = [ 'offending' => $matches[1] ];
					} elseif (preg_match('/foreign key constraint (?:failed|fails)/i', $message)) {
						// sqlite says `failed`, mysql (1451, 1452) says `fails`
						$error_key = 'foreign_key';
						$fk_info = $this->findInForeignKeys($message);
						$error_data = [
							'offending' => $fk_info['value'],
							'field' => $fk_info['field'],
							'table' => $fk_info['table'],
						];
						$error_data['details'] = $fk_info['details'] ?? '';
						if ($fk_info['kind'] === 'child' && $error_data['details'] !== '') {
							$error = "This record cannot be deleted because it is still referenced from: {details}";
						} elseif ($fk_info['kind'] === 'child') {
							$error = "This record cannot be deleted because it is still referenced from '{table}'";
						} elseif ($fk_info['field']) {
							$error = "The value '{offending}' in field '{field}' does not exist in the related table '{table}'";
						} elseif ($fk_info['table']) {
							$error = "Foreign key constraint failed on the related table '{table}'";
						} else {
							$error = "Foreign key constraint failed.";
						}
					}
					break;
			}
		}
		$error_key ??= get_class($e);
		$this->addError($error_key, Yii::t('churros', $error . ($devel_info !== '' ? '{devel_info}' : ''), $error_data + ['devel_info' => $devel_info]));
	}

	/**
	 * Finds out which foreign key the database complained about.
	 *
	 * MySQL names the tables and the columns in the message itself, so it is parsed
	 * first; sqlite just says that a constraint failed, and then the relations of the
	 * model are inspected instead.
	 *
	 * @param string $message the message of the IntegrityException
	 * @return array{field:string,value:string,table:string,kind:string} `kind` is
	 *   'child' when another table still references this record (a delete that can't
	 *   be done), 'parent' when this record points to a missing one, '' when unknown
	 */
	protected function findInForeignKeys(string $message = ''): array
	{
		$result = [ 'field' => '', 'value' => '', 'table' => '', 'kind' => '', 'details' => '' ];
		$relations = static::$relations ?? [];
		$attrs = $this->getAttributes();
		$pk = $this->getPrimaryKey();
		$pk_value = is_array($pk) ? implode(',', $pk) : (string) $pk;

		// mysql 1451/1452: ... fails (`db`.`child`, CONSTRAINT `fk` FOREIGN KEY (`col`) REFERENCES `parent` (`id`))
		if (preg_match('/foreign key constraint fails\s*\(\s*`?[^`.]*`?\.?`?([^`,\s)]+)`?\s*,\s*CONSTRAINT\s+`?[^`\s]*`?\s+FOREIGN KEY\s*\(([^)]*)\)\s*REFERENCES\s+`?([^`\s(]+)`?/is',
				$message, $matches)) {
			$columns = str_replace(['`', ' '], '', $matches[2]);
			if (preg_match('/Cannot delete or update a parent row/i', $message)) {
				// the offending table is the one that still points at this record
				return [ 'field' => $columns, 'value' => $pk_value,
					'table' => $matches[1], 'kind' => 'child' ];
			}
			$first_column = explode(',', $columns)[0];
			return [ 'field' => $columns, 'value' => (string) ($attrs[$first_column] ?? ''),
				'table' => $matches[3], 'kind' => 'parent' ];
		}

		// this record pointing at a missing one
		$oneToOneTypes = ['HasOne', 'OneToOne', 'JustHasOne'];
		foreach ($relations as $relName => $relDef) {
			if (!in_array($relDef['type'] ?? '', $oneToOneTypes, true) || empty($relDef['left'])) {
				continue;
			}
			$lefts = (array) $relDef['left'];
			$values = [];
			foreach ($lefts as $left) {
				$left_attr = strpos($left, '.') !== false
					? substr($left, strrpos($left, '.') + 1)
					: $left;
				$value = $attrs[$left_attr] ?? null;
				if ($value === null) {
					continue 2; // an incomplete key cannot be the offending one
				}
				$values[] = $value;
			}
			try {
				$related = $this->$relName;
				if ($related instanceof ActiveRecord && $related->getPrimaryKey()) {
					continue; // the related record does exist
				}
			} catch (\Exception $e) {
				// unable to load it: report it, as it is the best guess
			}
			// the first missing one is the offending key
			return [ 'field' => implode(',', $lefts), 'value' => implode(',', $values),
				'table' => $relDef['relatedTablename'] ?? $relDef['table'] ?? '', 'kind' => 'parent' ];
		}

		// nothing on this side: another table may still reference this record
		if ($pk_value !== '') {
			foreach ($relations as $relName => $relDef) {
				if (($relDef['type'] ?? '') !== 'HasMany') {
					continue;
				}
				try {
					if ($this->getRelation($relName, false) === null
						|| $this->getRelation($relName)->count() == 0) {
						continue;
					}
				} catch (\Throwable $e) {
					continue;
				}
				return [ 'field' => implode(',', (array) ($relDef['right'] ?? [])),
					'value' => $pk_value,
					'table' => $relDef['relatedTablename'] ?? $relDef['table'] ?? $relName,
					'kind' => 'child',
					'details' => $this->describeReferencingRows() ];
			}
		}

		// Last resort: ask the database. Not every model declares
		// static::$relations, and junction tables rarely show up there as
		// HasMany, so the loop above can come up empty on a delete that the
		// database did refuse.
		if ($pk_value !== '' && ($referencing = $this->findReferencingRows())) {
			$first = $referencing[0];
			return [ 'field' => $first['column'],
				'value' => $pk_value,
				'table' => $first['table'],
				'kind' => 'child',
				'details' => $this->describeReferencingRows($referencing) ];
		}
		return $result;
	}

	/**
	 * Which rows, in which tables, still point at this record.
	 *
	 * Walks the schema instead of the declared relations: the shape of
	 * TableSchema::$foreignKeys is `[0 => referenced table, child column =>
	 * referenced column, ...]` and both the sqlite and the mysql schemas build
	 * it the same way, so this works on either.
	 *
	 * Only runs when a delete has already failed, and getTableSchemas() is
	 * cached, so the cost does not matter.
	 *
	 * @param int $max_ids how many identifiers to collect per table
	 * @return array<int, array{table:string, column:string, count:int, ids:array}>
	 */
	protected function findReferencingRows(int $max_ids = 5): array
	{
		$found = [];
		try {
			$db = static::getDb();
			$schema = $db->getSchema();
			$my_table = $schema->getRawTableName(static::tableName());
			foreach ($schema->getTableSchemas() as $table) {
				if ($table->name === $my_table) {
					continue;
				}
				foreach ($table->foreignKeys as $fk) {
					$referenced = array_shift($fk);
					if (strcasecmp((string)$referenced, $my_table) !== 0) {
						continue;
					}
					// map every child column to the value of the parent column
					// it points at; an incomplete key cannot be the offending one
					$where = [];
					foreach ($fk as $child_column => $parent_column) {
						$value = $this->$parent_column ?? null;
						if ($value === null) {
							continue 2;
						}
						$where[$child_column] = $value;
					}
					if ($where === []) {
						continue;
					}
					$query = (new \yii\db\Query())->from($table->name)->where($where);
					$count = (int)$query->count('*', $db);
					if ($count === 0) {
						continue;
					}
					$ids = [];
					if ($table->primaryKey && count($table->primaryKey) === 1) {
						$ids = $query->limit($max_ids)
							->select($table->primaryKey[0])->column($db);
					}
					$found[] = [
						'table' => $table->name,
						'column' => implode(',', array_keys($where)),
						'count' => $count,
						'ids' => $ids,
					];
				}
			}
		} catch (\Throwable $e) {
			// the message is a courtesy: never let it mask the original error
			return [];
		}
		return $found;
	}

	/**
	 * The above, phrased for a person. Every table is listed, not just the
	 * first: after deleting the children of one, the next would refuse just the
	 * same and the user would be guessing again.
	 */
	protected function describeReferencingRows(?array $referencing = null): string
	{
		$referencing ??= $this->findReferencingRows();
		$parts = [];
		foreach ($referencing as $ref) {
			$part = Yii::t('churros', '{count} record(s) in \'{table}\'',
						   ['count' => $ref['count'], 'table' => $ref['table']]);
			if ($ref['ids']) {
				$shown = implode(', ', $ref['ids']);
				if ($ref['count'] > count($ref['ids'])) {
					$shown = Yii::t('churros', '{ids} and {rest} more',
									['ids' => $shown, 'rest' => $ref['count'] - count($ref['ids'])]);
				}
				$part .= " ($shown)";
			}
			$parts[] = $part;
		}
		return implode('; ', $parts);
	}

	/**
	 * Code copied from ActiveRecord::findByCondition.
	 * Always Adds the tablename to the primary key field
	 */
	static public function byPrimaryKey($condition)
	{
        $query = static::find();

        if (!ArrayHelper::isAssociative($condition) && !$condition instanceof ExpressionInterface) {
            // query by primary key
            $primaryKey = static::primaryKey();
            if (isset($primaryKey[0])) {
                $pk = $primaryKey[0];
				$pk = static::tableName() . '.' . $pk;
                // if condition is scalar, search for a single primary key, if it is array, search for multiple primary key values
                $condition = [$pk => is_array($condition) ? array_values($condition) : $condition];
            } else {
                throw new InvalidConfigException('"' . get_called_class() . '" must have a primary key.');
            }
        } elseif (is_array($condition)) {
            $aliases = static::filterValidAliases($query);
            $condition = static::filterCondition($condition, $aliases);
        }

        return $query->andWhere($condition);
	}

	public function relationsLabels(int $level): array
	{
		$tbname = $this->bareTableName();
		$ret[$tbname] = $title = static::getModelInfo('title_plural');
		static::recRelationsLabels($ret, $this, $level, $tbname, $title);
		return $ret;
	}

	static public function recRelationsLabels(array &$ret, $model, int $level, string $parent_relname, string $parent_title): void
	{
		if ($level == 0) {
			return;
		}
		foreach ($model::$relations as $relname => $relinfo) {
			$rel_model = $relinfo['modelClass'];
			$relname = "$parent_relname.$relname";
			if ($relinfo['type'] == 'HasMany' || $relinfo['type'] == 'ManyToMany') {
				$title = $rel_model::getModelInfo('title_plural');
			} else {
				$title = $rel_model::getModelInfo('title');
			}
			$ret[$relname] = $title . ' (' . $parent_title . ')';
			static::recRelationsLabels($ret, $rel_model, $level-1, $relname, $title);
		}
	}

	public function refreshableAttributes(): array
	{
		$ret = [];
		foreach ($this->getAttributes() as $k => $v) {
			if ($v instanceof \yii\db\ExpressionInterface) {
				$ret[] = $k;
			}
		}
		return $ret;
	}

	static public function refreshAttributes($event)
	{
		$model = $event->sender;
		$ra = $model->refreshableAttributes();
		if (count($ra)) {
			$values = $model::find()
				->where($model->getPrimaryKey(true))
				->select($ra)->asArray()->one();
			foreach ($values as $k => $v) {
				$model->$k = $v;
				$model->setOldAttribute($k,$v);
			}
		}
	}

	public function getRelaxedDirtyAttributes($names = null)
	{
		if ($names === null) {
			$names = $this->attributes();
		}
		$names = array_flip($names);
		$attributes = [];
		$old_attributes = $this->getOldAttributes();
		if ($old_attributes === null) {
			foreach ($this->_attributes as $name => $value) {
				if (isset($names[$name])) {
					$attributes[$name] = $value;
				}
			}
		} else {
			foreach ($this->getAttributes() as $name => $value) {
				if (isset($names[$name]) && (!array_key_exists($name, $old_attributes) || $this->isRelaxedValueDifferent($value, $old_attributes[$name]))) {
					$attributes[$name] = $value;
				}
			}
		}

		return $attributes;
	}

	private function isRelaxedValueDifferent($newValue, $oldValue)
	{
		if (is_array($newValue) && is_array($oldValue)) {
			// Only sort associative arrays
			$sorter = function (&$array) {
				if (ArrayHelper::isAssociative($array)) {
					ksort($array);
				}
			};
			$newValue = ArrayHelper::recursiveSort($newValue, $sorter);
			$oldValue = ArrayHelper::recursiveSort($oldValue, $sorter);
			return $newValue !== $oldValue;
		}
		if ($newValue === null || $oldValue === null) {
			return $newValue !== $oldValue;
		}
		if (is_bool($newValue) || is_bool($oldValue)) {
			return $newValue !== $oldValue;
		}
		return $newValue != $oldValue;
	}

	protected function relationOfModel($related_model): ?string
	{
		$cn = $related_model->className();
		foreach (static::$relations as $relname => $rel_info) {
			if ($rel_info['modelClass'] == $cn) {
				return $relname;
			}
		}
		// If it's a derived class like *Form, *Search, look up its parent
		$cn = get_parent_class($related_model);
		foreach (static::$relations as $relname => $rel_info) {
			if ($rel_info['modelClass'] == $cn) {
				return $relname;
			}
		}
		return null;
	}

	public function linkDetails($detail, ?string $relation_name = null): void
	{
		if (!$relation_name) {
			$relation_name = $this->relationOfModel($detail);
		}
		if (!$relation_name) {
			Yii::warning("No relation between " . get_class($this)
			. " and " . get_class($detail));
			return;
		}
		$relation_getter = "get" . ucfirst($relation_name);
		$relation = $this->$relation_getter();
		if ($relation->via) { // many2many
			foreach ($relation->via[1]->link as $left_field => $right_field) {
				$params[$detail->formName()][$left_field] = $this->$right_field;
				// $detail->$left_field = $this->$right_field;
			}
			// $params['_search_relations'] = $relation_name;
		} else if ($relation->multiple) {
			foreach ($relation->link as $left_field => $right_field) {
				$params[$detail->formName()][$left_field] = $this->$right_field;
				$detail->$left_field = $this->$right_field;
			}
		}
	}

} // trait ModelActiveRecordTrait
