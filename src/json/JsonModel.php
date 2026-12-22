<?php

namespace santilin\churros\json;

use Yii;
use JsonPath\JsonObject;
use yii\base\{InvalidConfigException};
use yii\helpers\{Url};
use santilin\churros\models\ModelTracesTrait;


class JsonModel extends \yii\base\Model
{
    use ModelTracesTrait;

    /** @var array<string, array<string, mixed>> */
    static public $relations = [];
    /** @var array<string, mixed> */
    static public $_model_info = [];
    static protected $parent_model_class;
    static protected $_locator = null;
    protected $_parent_model = null;
    protected $_attributes = [];
    /** @var bool whether this is a new record */
    protected $_is_new_record = true;
    protected $_path = null;
    protected $_json_modelable = null;
    protected $_id = null;
    protected $_json_object = null;
    protected $_related = null;

    public function __isset($name)
    {
        if (array_key_exists($name, $this->_attributes)) {
            return true;
        } else {
            return parent::__isset($name);
        }
    }

    public function __get($name)
    {
        if (array_key_exists($name, $this->_attributes)) {
            return $this->_attributes[$name];
        }
        if ($this->_related && array_key_exists($name, $this->_related) && $this->_related[$name] !== null) {
            return $this->_related[$name];
        }
        if (isset(static::$relations[$name])) {
            return $this->loadRelatedModels($name);
        }
        return parent::__get($name);
    }

    public function __set($name, $value)
    {
        if (array_key_exists($name, $this->_attributes)) {
            $this->_attributes[$name] = $value;
            return;
        }
        if (isset(static::$relations[$name])) {
            $rel_info = static::$relations[$name];
            $rel_name = $rel_info['relatedTablename'];
            if ($rel_info['type'] === 'HasMany') {
                $this->ensureJsonObject();
                if ($this->_json_object) {
                    $this->_json_object->set("$.{$rel_info['relatedTablename']}", $value);
                } else {
                    $this->_json_modelable->setJsonObject('$' . $this->_path, $value??[],
                        $this->_id ?: $this->getAttribute(static::$_locator), null);
                }
            } else {
                throw new \Exception("error en tipo de relación en __set");
            }
            return;
        }
        return parent::__set($name, $value);
    }

    public function ensureJsonObject(): void
    {
        if ($this->_json_object || !$this->_json_modelable || !$this->_path || !$this->_id) {
            return;
        }
        $parent_path = $this->_path;
        if (str_ends_with($this->_path, '/' . $this->_id)) {
            $parent_path = substr($this->_path, 0, -(strlen($this->_id) + 1));
        }
        $this->_json_object = $this->_json_modelable->getJsonObject($parent_path, $this->_id, static::$_locator);
    }

    public function getJsonModelable(): JsonModelable
    {
        return $this->_json_modelable;
    }

    public function setJsonModelable(JsonModel $other)
    {
        $this->_json_modelable = $other->_json_modelable;
    }

    public function jsonArrayToModels(array $json_array, ?string $child_class = null): array
    {
        $models = [];
        if (!$child_class) {
            $child_class = get_class($this);
        } // do not set parent_model as the fields are not loaded
        foreach ($json_array as $rk => $rm) {
            if (is_integer($rk) && ($rm === null || $rm === false)) {
                continue;
            }
            $child = new $child_class;
            $child->_json_modelable = $this->_json_modelable;
            $primary_key_set = false;
            if (is_array($rm)) {
                foreach ($rm as $fldname => $fldvalue) {
                    if ($child->hasAttribute($fldname)) {
                        if ($fldname === static::$_locator) {
                            $child->setPrimaryKey($fldvalue);
                            $primary_key_set = true;
                        } else {
                            $child->setAttribute($fldname, $fldvalue);
                        }
                    }
                }
            } else {
                $child->setAttributesFromNoArray($rm);
            }
            if (!$primary_key_set) {
                if (is_string($rk)) {
                    $child->setPrimaryKey($rk);
                } else if (is_string($rm)) {
                    $child->setPrimaryKey($rm);
                }
            }
            $child->setPath($this->getPath() . '/' . $child->_id);
            $child->afterFind();
            $models[] = $child;
        }
        return $models;
    }

    public function afterFind()
    {
        // trigger?
    }

    public function loadRelatedModels(string $relation_name): array|JsonModel
    {
        $rel_info = static::$relations[$relation_name];
        $rel_name = $rel_info['relatedTablename'];
        $rel_model_class = $rel_info['modelClass'];
        if ($rel_info['type'] === 'HasMany') {
            $this->ensureJsonObject();
            $json_objects = $this->_json_object?->get("$.$rel_name") ?: [];
            if (!is_array($json_objects)) {
                return [];
            }
            $related_models = $this->jsonArrayToModels($json_objects, $rel_model_class);
            return $related_models;
        } else {
            $child = new $rel_model_class;
            $child->_parent_model = $this;
            $child->setPath($this->getPath() . '/' . $child->jsonPath());
            $child->loadJson($this->_json_modelable, $this->_path . "/$rel_name");
            return $child;
        }
    }

    /**
     * Igual que loadRelatedModels() para una relación HasMany, pero envuelta en un
     * JsonModelQuery (o en la clase *Query propia del modelo si existe), para dar acceso
     * por método a scopes/orderBy/andWhere — igual que en ActiveRecord, donde la
     * PROPIEDAD de una relación hasMany ($model->foo) devuelve un array ya cargado y el
     * MÉTODO ($model->getFoo()) devuelve la ActiveQuery encadenable.
     */
    public function relatedModelsQuery(string $relation_name): JsonModelQuery
    {
        $rel_info = static::$relations[$relation_name];
        $rel_model_class = $rel_info['modelClass'];
        $related_models = $this->loadRelatedModels($relation_name);
        // La clase *Query generada (si la hay) vive en el sub-namespace "comp",
        // igual que para ActiveRecord: app\models\Foo -> app\models\comp\FooQuery
        $ns_pos = strrpos($rel_model_class, '\\');
        $query_class = ($ns_pos === false)
            ? $rel_model_class . 'Query'
            : substr($rel_model_class, 0, $ns_pos) . '\\comp\\' . substr($rel_model_class, $ns_pos + 1) . 'Query';
        if (class_exists($query_class)) {
            return new $query_class($related_models, $rel_model_class);
        }
        return new JsonModelQuery($related_models, $rel_model_class);
    }

    public function locator(): string
    {
        return static::$_locator??'_id';
    }

    public function getIsNewRecord(): bool
    {
        return $this->_is_new_record;
    }

    public function setIsNewRecord(bool $is_new)
    {
        $this->_is_new_record = $is_new;
    }

    public function getParentModel($force = false): ?JsonModel
    {
        if (empty(static::$parent_model_class)) {
            return $this->_parent_model;
        }
        if ($this->_parent_model === null || $force) {
            $this->_parent_model = null;
            if (!$this->_path) {
                return null;
            }
            $parts = array_filter($this->pathParts());
            if ((count($parts) % 2) === 0) {
                array_pop($parts);
            }
            if (count($parts) === 0) {
                return null;
            }
            $jp = $this->jsonPath();
            if ($this->jsonPath() === end($parts)) {
                array_pop($parts); // jsonPath
            } else {
                throw new \Exception($this->_path . ': invalid path');
            }
            $parent_id = array_pop($parts);
            $this->_parent_model = new static::$parent_model_class();
            $this->_parent_model->loadJson($this->_json_modelable,
                '/'. implode('/', $parts), $parent_id);
        }
        return $this->_parent_model;
    }

    public function setPath(string $path)
    {
        $this->_path = $path;
    }

    public function getPath(): string
    {
        return $this->_path;
    }

    public function fullPath(): string
    {
        if ($this->_id) {
            return $this->_path . '/' . $this->_id;
        } else {
            return $this->_path;
        }
    }

    public function getJsonObject(): ?JsonObject
    {
        $this->ensureJsonObject();
        return $this->_json_object;
    }

    public function attributes()
    {
        return array_keys($this->_attributes);
    }

    public function hasAttribute(string $attribute): bool
    {
        return array_key_exists($attribute, $this->_attributes);
    }

    public function setAttribute(string $attribute, $value)
    {
        $this->_attributes[$attribute] = $value;
    }

    /**
     * This method is invoked when an unsafe attribute is being massively assigned.
     * The default implementation will log a warning message if YII_DEBUG is on.
     * It does nothing otherwise.
     * @param string $name the unsafe attribute name
     * @param mixed $value the attribute value
     */
    public function onUnsafeAttribute($name, $value)
    {
        if (YII_DEBUG) {
            Yii::debug("Failed to set unsafe attribute '$name' in '" . get_class($this) . "'.", __METHOD__);
        }
    }

    public function getAttribute(string $attribute)
    {
        if ($this->hasAttribute($attribute)) {
            return $this->_attributes[$attribute];
        }
    }

    public function getJsonId()
    {
        return $this->_id;
    }

    public function getPrimaryKey($asArray = false)
    {
        $pk_fld = static::$_locator ?? static::$_model_info['code_field'] ?? null;
        if ($pk_fld) {
            if ($asArray) {
                return [ $pk_fld => $this->getAttribute($pk_fld) ];
            } else {
                return $this->getAttribute($pk_fld);
            }
        } else if ($asArray) {
            return [ '_id' => $this->_id ];
        } else {
            return $this->_id;
        }
    }

    static public function primaryKey()
    {
        $pk_fld = static::$_locator ?? static::$_model_info['code_field'] ?? null;
        if ($pk_fld) {
            return [ $pk_fld ];
        } else {
            return [];
        }
    }

    public function setPrimaryKey(array|string|int|null $id = null)
    {
        $locator = static::$_locator ?? null;
        if ($id === null) {
            if ($locator) {
                if (empty($this->getAttribute($locator))) {
                    $this->setAttribute($locator, $this->_id);
                } else {
                    $this->_id = $this->getAttribute($locator);
                }
            }
        } else if (is_array($id)) {
            foreach ($id as $id_k => $id_v) {
                $this->setAttribute($id_k, $id_v);
                if ($locator) {
                    if ($id_k === $locator) {
                        $this->setAttribute($id_k, $id_v);
                    }
                }
            }
        } else {
            $this->_id = $id;
            if ($locator) {
                $values = [ $locator => $id ];
                $this->setAttributes($values, false); // if safeonly, there can be recursion while getting scenarios
            }
        }
    }

    public function loadSearchModel(JsonModelable $json_modelable, string $json_path)
    {
        $this->_json_modelable = $json_modelable;
        $this->_path = $json_path; // . '/'. static::jsonPath();
    }

	public function loadJson(JsonModelable $json_modelable, ?string $json_path = null, ?string $id = null, ?string $locator = null):?JsonObject
    {
        $this->_json_modelable = $json_modelable;
        if ($id) {
            if (str_ends_with($json_path, '/' . $this->jsonPath() . '/' . $id)) {
                $this->path = $json_path;
                $json_path = substr($json_path, 0, -strlen('/' . $id));
            } else if (str_ends_with($json_path, '/' . $this->jsonPath() . "['$id']")) {
                $this->path = $json_path;
                $json_path = substr($json_path, 0, -strlen("['$id']"));
            } elseif (str_contains($id, '/')) {
                $this->_path = $json_path . "['" . $id . "']";
            } else {
                $this->_path = $json_path . '/' . $id;
            }
        } else {
            $this->_path = $json_path;
        }
        if ($locator === null) {
            $locator = static::$_locator;
        }
        $this->_json_object = $json_modelable->getJsonObject($json_path, $id, $locator);
        if ($id !== null) {
            // El padre de un hijo todavía no guardado (p.ej. un tabular inline en el
            // propio alta del padre) no tiene `_json_object`, pero su id ya se conoce
            // por el path: sin esto, el padre quedaba sin PK/locator (p.ej. `name`)
            // aunque siga siendo un registro nuevo (`_is_new_record` no cambia aquí)
            $this->setPrimaryKey($id);
        }
        if ($this->_json_object !== null) {
            $this->_is_new_record = false;
            $v = $this->_json_object->getValue();
            if ($v === null) {
            } else if (is_bool($v)) {
            } else if (is_string($v)) {
                if ($v !== $id) {
                    throw new InvalidConfigException("$v != $id");
                }
            } else {
                // setAttributes() (no un __set() por campo) para que un setAttributes()
                // propio de la subclase (p.ej. JsonController_Form, que desenvuelve
                // 'properties' en '__properties__*') se ejecute también al cargar, no
                // solo al guardar -- si no, el valor ya guardado nunca llega a esas
                // propiedades virtuales y el campo nace con su valor por defecto
                $this->setAttributes($v, false);
            }
            $this->afterFind();
        }
        return $this->_json_object;
    }

    public function rootJsonGet(string $path)
    {
        return $this->_json_modelable->getJsonValue($path);
    }

	public function beginTransaction()
    {
        return $this;
    }

    public function rollBack()
    {
    }

    public function commit()
    {
    }

    public function save($runValidation = true, $validateFields = null)
    {
        throw new \Exception("Nothing to save from here");
    }

	public function delete()
	{
        throw new \Exception("Nothing to delete from here");
    }

    public function setJsonProperties($json_object)
    {
        $props = $json_object->get('$');
        foreach ($props as $pk => $prop) {
            $this->setAttribute($pk, $prop);
        }
    }

    public function addErrorsAndWarnings(array $err)
    {
        foreach ($err as $k => $err_message) {
            if (strlen($err_message)>2) {
                switch (substr($err_message,0,2)) {
                    case 'E:':
                        $this->addError($k, $err_message);
                        $this->addTrace($err_message);
                        break;
                    case 'T:':
                        $this->addTrace($err_message);
                        break;
                    case 'W:':
                        $this->addWarning($k, $err_message);
                        $this->addTrace($err_message);
                    default:
                }
            }
        }
    }

    public function createChild(string $rel_name, ?string $form_class_name = null)
    {
        if (isset(static::$relations[$rel_name])) {
            $r = static::$relations[$rel_name];
            $rel_model_class = $r['modelClass'];
            if ($form_class_name !== null) {
                $child = new $form_class_name;
                if (!($child instanceof $rel_model_class)) {
                    throw new InvalidConfigException("$form_class_name is not derived from $rel_model_class");
                }
            } else {
                $child = new $rel_model_class;
            }
            $child->_parent_model = $this;
            $child->setPath($this->getPath() . '/' . $child->jsonPath());
            $child->setJsonModelable($this);
            return $child;
        } else {
            return null;
        }
    }

    public function createRelatedModels(string $relation_name,
        array $current_values = [], ?string $form_class_name = null): array|JsonModel
    {
        if (!empty($this->_related[$relation_name])) {
            return $this->_related[$relation_name];
        }
        $rel_info = static::$relations[$relation_name];
        $rel_model_class = $rel_info['modelClass'];
        if (!$form_class_name || $rel_model_class === $form_class_name) {
            return $this->getAttribute($relation_name);
        }
        $child = new $rel_model_class();
        if (!($child instanceof $rel_model_class)) {
            throw new InvalidConfigException("$form_class_name is not derived from $rel_model_class");
        }
        if ($rel_info['type'] === 'HasMany') {
            $related_models = [];
            foreach ($this->loadRelatedModels($relation_name) as $kr => $rel_model) {
                $child = new $form_class_name();
                $child->_parent_model = $this;
                $child->setPath($this->getPath() . '/' . $child->jsonPath());
                $child->setJsonModelable($this);
                $child->copy($rel_model);
                $related_models[$kr] = $child;
            }
            return $related_models;
        } else {
            $child->setPath($this->getPath() . '/' . $child->jsonPath());
            $child->setJsonModelable($this);
            $child->copy($this->getAttribute($relation_name));
            return $child;
        }
    }

    public function createChildren(string $relation_name, ?string $form_class_name = null)
    {
        return $this->createRelatedModels($relation_name, [], $form_class_name);
    }

    /**
     * Load all attributes including related attributes
     * @param $post
     * @param array $relations_in_form
     * @return bool
     */
    public function loadAll(array $post, array $relations_in_form = [], ?string $formName = null): bool
    {
        if ($formName === null) {
			$formName = $this->formName();
		}
        if ($this->load($post, $formName)) {
			if (count($relations_in_form) === 0) {
				return true;
			}
            $relations_in_model = static::$relations;
            $relations_handled = [];
            foreach ($relations_in_model as $rel_name => $model_relation) {
                foreach ($relations_in_form as $rel_form_name => $rel_form_relation) {
                    if ($rel_form_name !== $rel_name && $rel_form_relation !== $rel_name) {
                        continue;
                    }
                    if (isset($relations_handled[$rel_form_relation])) {
                        continue;
                    }
                    $related_model_name = $model_relation['model'];
                    if ($model_relation['type'] === 'HasOne' || $model_relation['type'] === "OneToOne") {
                        // Look for embedded relations data in the main form
                        $post_data = null;
                        if (isset($post[$formName][$rel_name]) && is_array($post[$formName][$rel_name])) {
                            $post_data = $post[$formName][$rel_name];
                        } else if (isset($post[$formName][$related_model_name]) && is_array($post[$formName][$related_model_name])) {
                            $post_data = $post[$formName][$related_model_name];
                        } else if (isset($post[$related_model_name]) && is_array($post[$related_model_name])) {
                            $post_data = $post[$related_model_name];
                        }
                        if ($post_data) {
                            $rel_model = new $model_relation['modelClass'];
                            $rel_model->setAttributes( $post_data );
                            $this->populateRelation($rel_name, $rel_model);
                            $relations_handled[$rel_form_relation] = true;
                        }
                    } else {
                        // HasMany or Many2Many outside of formName
                        $post_data = null;
                        if (isset($post[$formName][$rel_form_name]) && is_array($post[$formName][$rel_form_name])) {
                            $post_data = $post[$formName][$rel_form_name];
                        } else if (isset($post[$formName][$rel_form_relation]) && is_array($post[$formName][$rel_form_relation])) {
                            $post_data = $post[$formName][$rel_form_relation];
                        } else if (isset($post[$rel_form_name]) && is_array($post[$rel_form_name])) {
                            $post_data = $post[$rel_form_name];
                        } else if (isset($post[$rel_form_relation]) && is_array($post[$rel_form_relation])) {
                            $post_data = $post[$rel_form_relation];
                        } else if ($rel_form_name !== $related_model_name && $rel_form_relation !== $related_model_name) {
                            if (isset($post[$formName][$related_model_name]) && is_array($post[$formName][$related_model_name])) {
                                $post_data = $post[$formName][$related_model_name];
                            } else if (isset($post[$related_model_name]) && is_array($post[$related_model_name])) {
                                $post_data = $post[$related_model_name];
                            }
                        }
                        if ($post_data) {
                            $this->loadToRelation($rel_name, $post_data);
                            $relations_handled[$rel_form_relation] = true;
                        } else {
                            $this->_related[$rel_name] = [];
                        }
                    }
                }
            }
            return true;
        }
        return false;
    }

    /**
     * Refactored from loadAll() function
     * @param string $rel_name
     * @param array $post_data
     * @return void
     */
    public function loadToRelation(string $rel_name, array $post_data): void
    {
        /* @var $this JsonModel */
        /* @var $relObj JsonModel */
        /* @var $relModelClass string */
        $relation = static::$relations[$rel_name];
		$relModelClass = $relation['modelClass'];
		$container = [];
        $relPKAttr = [ $relModelClass::$_locator ?? 'id' ];
        if ($relation['type'] === 'HasMany') {
            foreach ($post_data as $form_values) {
                $relObj = new $relModelClass;
                $relObj->setJsonModelable($this);
                $relObj->_parent_model = $this;
                if (!is_array($form_values)) {
                    $form_values = [$relPKAttr[0] => $form_values];
                }
                if (count($form_values)) {
                    foreach ($form_values as $p => $v) {
                        $relObj->setAttribute($p, $v);
                    }
                    // Remove attributes not in the form (to avoid removing values when the form doesn't have all the fields)
                    $relObj->_attributes = array_intersect_key($relObj->_attributes, $form_values);
                    $relObj->afterFind();
                    $relObj->path = $this->_path . '/' . $relObj->jsonPath() . '/' . $relObj->_id;
                    $container[] = $relObj;
                }
            }
        } else if ($relation['type'] === 'ManyToMany') {
            foreach ($post_data as $form_values) {
				if (is_array($form_values)) {
					$id = $form_values[$relPKAttr[0]];
					$relObj = empty($id) ? new $relModelClass : $relModelClass::findOne($id);
					$relObj->load($form_values);
				} else {
					$id = $form_values;
					$relObj = [ $relPKAttr[0] => $id ];
				}
				$container[] = $relObj;
			}
        }
        $this->_related[$rel_name] = $container;
    }

	public function setAttributesFromNoArray($any): void
    {
    }

	protected function relationOfModel($related_model): ?string
	{
		$cn = $related_model->className();
		foreach (self::$relations as $relname => $rel_info) {
			if ($rel_info['modelClass'] === $cn) {
				return $relname;
			}
		}
		// If it's a derived class like *Form, *Search, look up its parent
		$cn = get_parent_class($related_model);
		foreach (self::$relations as $relname => $rel_info) {
			if ($rel_info['modelClass'] === $cn) {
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
		$relation = call_user_func($this, $relation_getter);
		if ($relation->via) { // many2many
			foreach ($relation->via[1]->link as $left_field => $right_field) {
				$params[$detail->formName()][$left_field] = $this->getAttribute($right_field);
				// $detail->$left_field = $this->$right_field;
			}
			// $params['_search_relations'] = $relation_name;
		} else if ($relation->multiple) {
			foreach ($relation->link as $left_field => $right_field) {
				$params[$detail->formName()][$left_field] = $this->getAttribute($right_field);
				$detail->setAttribute($left_field, $this->getAttribute($right_field));
			}
		}
	}

	public function linkToMe(string|bool $format = 'long', string $action = 'view',
                             bool $global = false, ?string $base_route = null): string
	{

		if ($base_route === null) {
			$base_route = Yii::$app->module?->id;
			if ($base_route) {
				$base_route .= '/';
			}
		}
		$link = $base_route . $this->pathToUrl($action);
        $url = Url::to([$link, 'id' => $this->getPrimaryKey()], $global);
		if ($format === false) {
			return $url;
		} else {
			return \yii\helpers\Html::a($this->recordDesc($format, 0), $url);
		}
	}


	public function pathParts(?string $str = null): array
    {
        if ($str === null) {
            $str = $this->_path;
        }

        $result = [];
        $buffer = '';
        $in_single_quote = false;
        $in_bracket = false;

        $len = strlen($str);
        for ($i = 0; $i < $len; $i++) {
            $c = $str[$i];

            // Toggle single quote state
            if ($c === "'" && !($i > 0 && $str[$i-1] === '\\')) {
                $in_single_quote = !$in_single_quote;
            } else if ($c === '[' && !$in_single_quote) {
                // Split on [ when outside quotes
                $in_bracket = true;
                $result[] = $buffer;
                $buffer = '';
            } elseif ($c === ']' && $in_bracket && !$in_single_quote) {
                $in_bracket = false;
            }
            elseif ($c === '/' && !$in_single_quote) {
                // Split on / when outside quotes
                $result[] = $buffer;
                $buffer = '';
            } else {
                $buffer .= $c;
            }
        }

        // Last chunk
        if (!empty($buffer)) {
            $cleanPart = static::cleanPathPart(trim($buffer));
            if ($cleanPart !== '') {
                $result[] = $cleanPart;
            }
        }

        return $result;
    }

    private static function cleanPathPart(string $part): string
    {
        $part = trim($part);
        // Handle "['Tarea']" → "Tarea"
        if (strlen($part) > 4 &&
            $part[0] === "'" && $part[1] === '[' &&
            substr($part, -2) === "']") {
            return substr($part, 2, -2);
        }
        return $part;
    }

    public function updateFields(array $props): bool
    {
        $this->setAttributes($props, true); // safe only
        return true;
    }

} // class
