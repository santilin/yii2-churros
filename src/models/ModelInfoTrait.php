<?php

namespace santilin\churros\models;

use Yii;
use yii\db\{ActiveRecord,ActiveQuery};
use santilin\churros\json\JsonModel;
use yii\base\{InvalidConfigException,InvalidArgumentException};
use yii\helpers\{ArrayHelper,Html,Url};
use santilin\churros\helpers\{YADTC,AppHelper,FormHelper};
use santilin\churros\lang\EsHelper;

trait ModelInfoTrait
{
	use ModelSuccessesTrait, ModelWarningsTrait, ModelTrait;

	// For validators only
    static public function empty($value)
    {
		return empty($value);
	}

	static public function bareTableName()
	{
		return strtr( self::tableName(), [ '{' => '', '}' => '', '%' => '' ] );
	}

	public function get__title()
	{
		return static::getModelInfo('title');
	}

	public function get__recordDesc()
	{
		return $this->recordDesc();
	}

	/// Traits can not have constants
	static $ENGLISH_MALE_WORDS = [
		"la" => "the",
		"La" => "The",
		"las" => "the",
		"Las" => "The",
		"una" => "one",
		"un_a" => "one",
		"Una" => "One",
		"Un_a" => "One",
		"esta" => "this",
		"Esta" => "This",
		"estas" => "these",
		"Estas" => "These",
		"otra" => "other",
		"Otra" => "Other",
		"otras" => "other",
		"Otras" => "Other",
	];

	public function t($category, $message, $params = [], $language = null): string
	{
		$t_params = array_filter($params, function($value) { return is_string($value); });
		$translated = Yii::t($category, $message, $t_params, $language);
		$ret = $this->tr_params($translated, $params);
		$placeholders = [];
		if (preg_match_all('/({([a-zA-Z0-9\._]+)})+/', $ret, $matches)) {
			if ($language === null) {
				$language = Yii::$app->language;
			}
			if (($language === 'es' || substr(Yii::$app->language,0,2) === 'es')) {
				$male_words = EsHelper::SPANISH_MALE_WORDS;
			} else {
				$male_words = self::$ENGLISH_MALE_WORDS;
			}
			$female = $this->getModelInfo('female');
			foreach ($matches[2] as $match) {
				if (isset($male_words[$match])) {
					$placeholders['{'.$match.'}'] = $female ? $match : $male_words[$match];
				}
			}
		}
		if (count($placeholders)) {
			return strtr($ret, $placeholders);
		} else {
			return $ret;
		}
	}

	/**
	 * Reemplaza en $message los placeholders propios del modelo, sin traducir
	 * nada, sin parámetro de idioma y sin las palabras de género (male_words,
	 * que se quedan en t()): {model.xxx}, {title}, {Title}, {title_plural},
	 * {Title_plural}, {record}, {record_link}, {record_url} y
	 * {record_long|medium|short}. Los placeholders de campo aceptan el
	 * sufijo de formato de recordDesc: {model.fecha%D} con %D fecha y %T
	 * fecha+hora del formatter de la app. Útil para mensajes ya traducidos
	 * o que no pasan por Yii::t.
	 */
	public function tr_params(string $message, array $params = []): string
	{
		$matches = $placeholders = [];
		if (preg_match_all('/{([a-zA-Z0-9\._]+)(\%([^}])*)*}+/', $message, $matches)) {
			foreach ($matches[0] as $n => $match) {
				$field = $matches[1][$n];
				if (substr($field,0,6) === 'model.') {
					$placeholders[$match] = $this->placeholderValue(substr($field, 6), $matches[2][$n]);
				} else switch( $field) {
				case 'title':
					$placeholders[$match] = lcfirst(static::getModelInfo('title'));
					break;
				case 'title_plural':
					$placeholders[$match] = lcfirst(static::getModelInfo('title_plural'));
					break;
				case 'Title':
					$placeholders[$match] = ucfirst(static::getModelInfo('title'));
					break;
				case 'Title_plural':
					$placeholders[$match] = ucfirst(static::getModelInfo('title_plural'));
					break;
				case 'record':
					$placeholders[$match] = $this->recordDesc();
					break;
				case 'record_link':
					if (Yii::$app->controller) {
						$placeholders[$match] = $this->linkToMe('medium');
					} else {
						$placeholders[$match] = $this->recordDesc();
					}
					break;
				case 'record_url':
					$placeholders[$match] = $this->linkToMe(false, 'view');
					break;
				case 'record_long':
					$placeholders[$match] = $this->recordDesc('long');
					break;
				case 'record_medium':
					$placeholders[$match] = $this->recordDesc('medium');
					break;
				case 'record_short':
					$placeholders[$match] = $this->recordDesc('short');
					break;
				}
			}
		}
		return strtr($message, $placeholders);
	}

	/**
	 * Valor de un campo de este modelo para un placeholder con sufijo de
	 * formato (el mismo mecanismo que usa recordDesc): sin sufijo, el valor
	 * crudo; %D, la fecha; %T, la fecha y hora del formatter de la app;
	 * %_a, el label del allowed_value. Si el valor es otro modelo, se
	 * devuelve con su recordDesc().
	 */
	public function placeholderValue(string $field, string $suffix = '',
		?string $format = null, int $max_len = 0): mixed
	{
		$value = ArrayHelper::getValue($this, $field);
		if (is_object($value) && method_exists($value, 'recordDesc')) {
			$value = $value->recordDesc($format, $max_len);
		}
		return match ($suffix) {
			// sin valor: el formatter sacaría su nullDisplay ((no definido)), que
			// en las descripciones de registro no aporta nada
			'%D' => $value === null || $value === '' ? '' : Yii::$app->formatter->asDate($value),
			'%T' => $value === null || $value === '' ? '' : Yii::$app->formatter->asDateTime($value),
			'%_a' => call_user_func([$this, 'get' . AppHelper::modelize($field) . 'Label']),
			default => $value,
		};
	}

	public function recordDesc(?string $format = null, int $max_len = 0, $context = null): string
	{
		$encode = true;
		if ($format !== null) {
			if (str_ends_with($format, '_no_enc')) {
				$encode = false;
				$format = substr($format, -strlen('_no_enc'));
			}
		}
		$ret = $_format = '';
		if (!$format || $format === 'short') {
			$_format = self::getModelInfo('record_desc_format_short');
		} elseif ($format === 'medium' || $format === 'form_title') {
			$_format = self::getModelInfo('record_desc_format_medium');
		} elseif ($format === 'long' || $format === 'large' || $format === 'full') {
			$_format = self::getModelInfo('record_desc_format_long');
		} elseif ($format === 'changes') {
			// un modelo puede redefinir cómo se describe a sí mismo en el histórico de
			// cambios sin afectar al resto de usos de recordDesc(); si no lo redefine,
			// se queda en 'short' (más corto que el 'long' que se usaba antes aquí)
			$_format = self::getModelInfo('record_desc_format_long');
		} else if ($format === 'code&desc') {
			$fields = static::findCodeAndDescFields();
			$_format = '{' . implode('}, {',array_filter($fields)) . '}';
		} else if ($format == 'desc') {
			$fields = static::findDescFields();
			$_format = '{' . implode('}, {',array_filter($fields)) . '}';
		} else {
			$_format = $format;
		}
		if (!$_format) {
			$fields = static::findCodeAndDescFields();
			$_format = '{' . implode('}, {',array_filter($fields)) . '}';
		}
		$values = $matches = [];
		if (preg_match_all('/{([a-zA-Z0-9\._]+)(\%([^}])*)*}+/', $_format, $matches)) {
			foreach ($matches[0] as $n => $match) {
				$value = $this->placeholderValue($matches[1][$n], $matches[2][$n], $format, $max_len);
				$sprintf_part = $matches[2][$n];
				if ($sprintf_part === '' || in_array($sprintf_part, ['%T', '%D', '%_a'])) {
					// los sufijos de formato se resuelven en placeholderValue()
					$sprintf_part = "%s";
				}
				$_format = str_replace($match, $sprintf_part, $_format);
				if ($encode) {
					$values[] = Html::encode($value);
				} else {
					$values[] = $value;
				}
			}
			$ret = trim(sprintf($_format, ...$values));
			// separadores huérfanos por placeholders vacíos (p. ej. "a, , c" → "a, c")
			$ret = preg_replace('/(?:,\s*){2,}/u', ', ', $ret);
			$ret = preg_replace('/^\s*,\s*|\s*,\s*$/u', '', $ret);
		} else {
			$ret = $_format;
		}
		if ($max_len == 0) {
			return $ret;
		} else if ($max_len < 0) {
			return substr($ret, 0, -$max_len);
		} else {
			$len = strlen($ret);
			if ($len > $max_len) {
				$ret = mb_substr($ret, 0, floor($max_len/2)-2) . '...' . mb_substr($ret, -floor($max_len/2)+2);
			}
		}
		return $ret;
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
		$link = $base_route . self::getModelInfo('controller_name') . "/$action";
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

	// Used in grids & views
	public function linkTo(string $action, string $prefix = '', string $format = 'short', int $max_len = 0)
	{
		$url = $prefix;
		if ($url !== '') {
			$url .= "/";
		}
		$url .= $this->controllerName();
		if ($this->getIsNewRecord()) {
			$url .= '/create';
			return \yii\helpers\Html::a($this->t('app', "Create {title}"), $url);
		} else {
			$url .= "/$action";
			return \yii\helpers\Html::a($this->recordDesc($format, $max_len),
					[$url, 'id' => $this->getPrimaryKey() ]);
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

	public function setDefaultValues()
	{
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


	static public function createFromDefault($number = 1)
    {
		$ret = [];
		for( $count = 0; $count < $number; ++$count) {
			$modelname = get_called_class();
			$model = new $modelname;
			$model->setDefaultValues();
			if ($number == 1) {
				return $model;
			} else {
				$ret[] = $model;
			}
		}
		return $ret;
    }

	static public function createFromFaker(string $template_filename, $number = 1)
	{
		if (!file_exists($template_filename)) {
			throw new \Exception("Faker template file not found: $template_filename");
		}
		$template = require $template_filename;
		$faker = \Faker\Factory::create('es_ES');
		$faker->addProvider(new \santilin\churros\fakers\Base($faker));
		$faker->addProvider(new \santilin\churros\fakers\Person($faker));
		$faker->addProvider(new \santilin\churros\fakers\Address($faker));
		$faker->addProvider(new \santilin\churros\fakers\PhoneNumber($faker));

		$ret = [];
		for ($count = 0; $count < $number; ++$count) {
			$modelname = get_called_class();
			$model = new $modelname;
			$attributes = [];
			foreach ($template as $field => $generator) {
				if (is_string($generator)) {
					$attributes[$field] = $faker->parse($generator);
				} elseif (is_callable($generator)) {
					$attributes[$field] = $generator($faker);
				} else {
					$attributes[$field] = $generator;
				}
			}
			$model->setAttributes($attributes, false);
			if ($number == 1) {
				return $model;
			} else {
				$ret[] = $model;
			}
		}
		return $ret;
	}

    public function controllerName($prefix = '')
    {
		$c = self::getModelInfo('controller_name');
		if (!$c) {
			$c = AppHelper::stripNamespaceFromClassName($this);
			$c = lcfirst(str_replace("Search", "", $c));
		}
		return $prefix . $c;
    }

    public function viewPath(string $prefix = ''): string
    {
		$c = AppHelper::stripNamespaceFromClassName($this);
		$c = lcfirst(str_replace("Search", "", $c));
		return "$prefix$c/";
    }


	function getLastTwoParts($string) {
		$lastDotPosition = strrpos($string, '.');
		if ($lastDotPosition === false) {
			return $string;
		}

		$secondLastDotPosition = strrpos($string, '.', $lastDotPosition - strlen($string) - 1);
		if ($secondLastDotPosition === false) {
			return $string;
		}

		return substr($string, $secondLastDotPosition + 1);
	}


	public function relationToModel($related_model): array
	{
		$cn = $related_model->className();
		foreach (self::$relations as $relname => $rel_info) {
			if ($rel_info['modelClass'] == $cn) {
				$rel_info['name'] = $relname;
				return $rel_info;
			}
		}
		// If it's a derived class like *Form, *Search, look up its parent
		$cn = get_parent_class($related_model);
		foreach (self::$relations as $relname => $rel_info) {
			$rel_info['name'] = $relname;
			if ($rel_info['modelClass'] == $cn) {
				return $rel_info;
			}
		}
		return [];
	}

	/**
	 * Determines the related field of this model to another model.
	 *
	 * This method analyzes the relationships defined in the current class and attempts to find
	 * the corresponding field that relates to the provided model.
	 *
	 * @param object $related_model The model object for which to find the related field.
	 * @return string|array|null Returns:
	 *                           - A string representing the field name for simple relations.
	 *                           - An array containing the join table and field for ManyToMany relations.
	 *                           - Null if no relation is found.
	 */
	public function relatedFieldForModel($related_model): string|array|null
	{
		$tc = get_class($this);
		$oc = get_class($related_model);
		$cn = $related_model->className();
		$relations = self::$relations;
		$related_field = null;
		foreach (self::$relations as $relname => $rel_info) {
			if ($rel_info['modelClass'] == $cn) {
				if ($rel_info['type'] == 'ManyToMany') {
					// $rel_field = $this->getLastTwoParts($rel_info['right']);
					$rel_field = $rel_info['other'];
					return [$rel_info['join'], $rel_field];
				}
				$related_field = $rel_info['left'];
				break;
			}
		}
		if (empty($related_field)) {
			// If it's a derived class like *Form, *Search, look up its parent
			$cn = get_parent_class($related_model);
			foreach (self::$relations as $relname => $rel_info) {
				if ($rel_info['modelClass'] == $cn) {
					if ($rel_info['type'] == 'ManyToMany') {
						continue;
					}
					$related_field = $rel_info['left'];
					break;
				}
			}
		}
		if (!empty($related_field) && !is_array($related_field)) {
			list($table, $field) = AppHelper::splitFieldName($related_field);
			return $field;
		}
		return null;
    }

	public function addErrorsFrom(ModelInfoTrait|JsonModel|\yii\db\ActiveRecord $model, ?string $key = null)
	{
		if ($key !== null) {
			$key = $key . '.';
		}
		foreach ($model->getErrors() as $k => $error) {
			foreach ($error as $err_msg) {
				$this->addError($key . $k, $err_msg);
			}
		}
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

	public function getOneError():string
	{
		$errors = $this->getFirstErrors(false);
		if (count($errors)) {
			return reset($errors);
		} else {
			return '';
		}
	}

	/**
	 * Returns at least one field that can be used as a code for this model
	 */
	static public function findCodeField()
	{
		$fields = explode(',',static::getModelInfo('code_field'))
			+ explode(',',static::getModelInfo('desc_field'));
		if (count($fields)) {
			return array_pop($fields);
		} else {
			return [ $this->getPrimaryKey(), '' ];
		}
	}

	static public function findCodeAndDescFields(?string $relname = null): array
	{
		if ($relname == null) {
			$r0 = array_filter(explode(',',static::getModelInfo('code_field')));
			$r1 = array_filter(explode(',',static::getModelInfo('desc_field')));
			return array_merge($r0,$r1);
		} else if (isset(static::$relations[$relname])) {
			$relmodelname = static::$relations[$relname]['modelClass'];
			$relmodel = $relmodelname::instance();
			return $relmodel::findCodeAndDescFields();
		} else {
			return [];
		}
	}

	static public function findDescFields(?string $relname = null): array
	{
		if ($relname == null) {
			return array_filter(explode(',',static::getModelInfo('desc_field')));
		} else if (isset(static::$relations[$relname])) {
			$relmodelname = static::$relations[$relname]['modelClass'];
			$relmodel = $relmodelname::instance();
			return $relmodel::findDescFields();
		} else {
			return [];
		}
	}

	public function handyFieldValues(string $fldname,
		string|null $format = null,
		string|null $model_format = null,
		array|string|null $scope = null,
		?string $filter_fields = null,
		ActiveQuery|null $q = null): ?array
	{
		$ret = static::customFieldValues($fldname, $format, $model_format, $scope, $filter_fields);
		if ($ret === null) {
			throw new \Exception("field '$fldname' not supported in " . get_called_class() . "::handyFieldValues() ");
		}
		// Only the models that don't generate their own handyFieldValues() get here,
		// and those never applied the format to what customFieldValues() returned:
		// a 'value' asked for from a form came back as the whole list.
		if ($format && $ret) {
			return $this->formatHandyFieldValues($fldname, $ret, $format);
		}
		return $ret;
	}

	public function customFieldValues(string $fldname,
		string|null $format = null,
		string|null $model_format = null,
		array|string|null $scope = null,
		?string $filter_fields = null,
		ActiveQuery|null $q = null): ?array
	{
		return null;
	}

	public function formatHandyFieldValues(string $fldname, array $values, string $format): array
	{
		if ($format === 'ids') {
			return array_keys($values);
		} else if ($format === 'values') {
			return array_values($values);
		} else if ($format === 'value') {
			return [$values[$this->$fldname] ?? null];
		} else if ($format === 'select2') {
			return ArrayHelper::map($values, 1, 0, 2);
		} else if ($format === 'group' || $format == 'grouped') {
			$ret = [];
			foreach ($values as $k => $v) {
				$ret[$v[1]][$k] = $v[0];
			}
			return $ret;
		} else if ($format === 'ungroup' || $format === 'range' ) {
			return AppHelper::unGroupValues($values);
		} else if ($format === 'selectize') {
			$ret = [];
			foreach( $values as $k => $v) {
				$ret[] = [ 'value' => $k, 'text' => $v ];
			}
			return $ret;
		} else {
			return $values;
		}
	}

	/**
	 * Inline validator that evaluates handyFieldValues range at validation time.
	 * Use in rules() as: ['field', 'validateInRange', 'params' => ['field' => 'name', 'allowArray' => false, 'strict' => false, 'not' => false]]
	 */
	public function validateInRange($attribute, $params)
	{
		$field = $params['field'] ?? $attribute;
		$allowArray = $params['allowArray'] ?? false;
		$strict = $params['strict'] ?? false;
		$not = $params['not'] ?? false;
		$range = array_keys($this->handyFieldValues($field, 'range'));
		$value = $this->$field;
		if ($allowArray && is_string($value) && str_contains($value, ',') && !in_array($value, $range, $strict)) {
			// Campos "is_array" guardados como una sola columna CSV (p.ej.
			// "AH,INSCRIP_MULTI") en vez de como array PHP real: se tratan
			// igual que un array, separando por comas.
			$value = array_map('trim', explode(',', $value));
		}
		if (is_array($value)) {
			if (!$allowArray) {
				$this->addError($attribute, Yii::t('churros', '{attribute} is an array.', [
					'attribute' => $this->getAttributeLabel($attribute),
				]));
				return;
			}
			$valid = true;
			foreach ($value as $v) {
				if (!in_array($v, $range, $strict)) {
					$valid = false;
					break;
				}
			}
		} else {
			$valid = in_array($value, $range, $strict);
		}
		if ($not ? $valid : !$valid) {
			$shown_value = is_array($value) ? implode(', ', $value) : $value;
			$this->addError($attribute, Yii::t('churros', '{attribute} value `{shown_value}` is not in its range of values: {range}', [
					'attribute' => $this->getAttributeLabel($attribute),
					'shown_value' => $shown_value,
					'range' => implode(', ', $range),
				]));
		}
	}

	public function asDate($fldname): ?YADTC
	{
		return YADTC::fromSQL($this->$fldname);
	}


	public function asCurrency($fldname, $currency = null, $options = [], $textOptions = []): string
	{
		return Yii::$app->formatter->asCurrency($this->$fldname, $currency, $options, $textOptions);
	}

	public function resetPrimaryKeys()
	{
		foreach ($this->primaryKey() as $key_name) {
			$this->$key_name = null;
		}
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
		self::recRelationsLabels($ret, $this, $level, $tbname, $title);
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
			self::recRelationsLabels($ret, $rel_model, $level-1, $relname, $title);
		}
	}

	public function reportFilterWhere($fldname, $value): array
	{
		$value = FormHelper::toOpExpression($value, false);
		if (!isset($value['v']) || $value['v'] === null) {
			return [];
		}
		return $this->addFieldToFilterWhere($fldname, $value);
	}

	/**
	 * Function shared by search and report
	 */
	public function searchFilterWhere(string $tablename, string $fldname, string $operator): array|string|\yii\db\Expression
	{
		$value = $this->__get($fldname);
		if (!isset($value['op']) && !isset($value['v'])) {
			$value = ['op' => $operator, 'v' => $value];
		} else if (!isset($value['v'])) {
			$value['v'] = null;
		}

		if ($value['v'] === null
			|| $value['v'] === ''
			|| (is_array($value['v']) && empty($value['v']))) {
			return [];
		}
		return $this->addFieldToFilterWhere($tablename, $fldname, $value);
	}

	public function addFieldToFilterWhere(string $tablename, string $fldname, array $value): array|string|\yii\db\Expression
	{
		return $this->baseAddFieldToFilterWhere(($tablename ? $tablename . '.' : '') . $fldname, $value);
	}

	public function baseAddFieldToFilterWhere(string $fldname, array $value): array
	{
		if (is_array($value['v'])) {
			return ['in', $fldname, $value['v']];
		}

		switch ($value['op']) {
			case "=":
				return [$fldname => $value['v']];
			case "<>":
			case ">=":
			case "<=":
			case ">":
			case "<":
			case "NOT LIKE":
			case "LIKE":
				return [$value['op'], $fldname, $value['v']];
			case "START":
				return ['LIKE', $fldname, $value['v'] . '%', false];
			case "NOT START":
				return ['NOT LIKE', $fldname, $value['v'] . '%', false];
			case "BETWEEN":
			case "NOT BETWEEN":
				return array_merge([$value['op'], $fldname], explode(',', $value['v']));
			case "bool":
			case "BOOL":
				$boolValue = ($value['v'] == 'true') ? 1 : ($value['v'] == 'false' ? 0 : boolval($value['v']));
				return [$fldname => $boolValue];
			case 'IN':
				if (is_array($value['v'])) {
					return [ 'IN', $fldname, $value['v'] ];
				} elseif (is_string($value['v'])) {
					return [ 'IN', $fldname, explode(',', $value['v']) ];
				} elseif (is_numeric($value['v'])) {
					return [ '=', $fldname, $value['v']];
				}
			default:
				throw new InvalidArgumentException($value['op'] . ': operator not supported');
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

	public function copy($other)
	{
		$this->setAttributes($other->getAttributes(), false);
		$this->setIsNewRecord($other->getIsNewRecord());
		$this->setPrimarykey($other->getPrimaryKey(true));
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
		foreach (self::$relations as $relname => $rel_info) {
			if ($rel_info['modelClass'] == $cn) {
				return $relname;
			}
		}
		// If it's a derived class like *Form, *Search, look up its parent
		$cn = get_parent_class($related_model);
		foreach (self::$relations as $relname => $rel_info) {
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

	public function dumpErrors(bool $encode = false, string $sep = "\n"): string
	{
		// Copied from Html::collectErrors
		// If there are the same error messages for different attributes, array_unique will leave gaps
		// between sequential keys. Applying array_values to reorder array keys.
		$lines = array_values(array_unique($this->getErrorSummary(true)));
		if ($encode) {
			foreach ($lines as &$line) {
				$line = Html::encode($line);
			}
		}
		return join($sep, $lines);
	}

	public function getAttributeValues(array $names): array
	{
		$ret = [];
		foreach ($names as $name) {
			$ret[] = ArrayHelper::getValue($this, $name);
		}
		return $ret;
	}

} // trait ModelInfoTrait
