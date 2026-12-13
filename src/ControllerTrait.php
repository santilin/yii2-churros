<?php

namespace santilin\churros;

use Yii;
use yii\helpers\{ArrayHelper,Html,StringHelper,Url};
use santilin\churros\helpers\{AppHelper, FormHelper};

trait ControllerTrait
{
	static public function getModelName(bool $short = false): string
	{
		if ($short) {
			return AppHelper::lastWord(static::$_model_name, '\\');
		} else {
			return static::$_model_name;
		}
	}

	static public function findRelationsInForm(array $form_params): array
	{
		if (!isset($form_params['_form_relations'])) {
			return [];
		}
		if (is_string($form_params['_form_relations'])) {
			try {
				$relations = json_decode($form_params['_form_relations'], JSON_OBJECT_AS_ARRAY | JSON_THROW_ON_ERROR);
			} catch (JsonException $e) {
				$relations = explode(',', $form_params['_form_relations']);
			}
		} else {
			$relations = $form_params['_form_relations'];
		}
		$ret = [];
		foreach ($relations as $rk => $rn) {
			$rpos = strrpos($rk, '\\');
			if ($rpos !== FALSE) {
				$ret[substr($rk, $rpos+1)] = $rn;
			} else {
				$ret[$rk] = $rn;
			}
		}
		return $ret;
	}

	/**
	 * One model per posted row, for the multiple forms.
	 *
	 * A multiple form posts one entry per row, named Model[key][attribute], so
	 * what has to be loaded is not one model but one per row. Each row goes
	 * through the very same loadAll() a single form uses, relations included:
	 * a row is a whole post for its model, only without its form name, so it is
	 * put back under it before loading, which is where loadAll() looks.
	 *
	 * It is the loadAll() of a multiple form, and it goes where loadAll() goes:
	 * in the BEFORELOAD of the action.
	 *
	 * The form model of the action says everything that is needed: what to look
	 * for in the post is its formName(), and what to fill each row into is its
	 * own class. That is the same model the view builds the fields from, so
	 * both ends cannot drift apart.
	 *
	 * Same contract as loadAll(): says whether the form arrived and leaves what
	 * it brought. What it fills is an array of models instead of one model, so
	 * it is taken by reference.
	 *
	 * False means the inputs are not there: it is the first drawing of the form
	 * and there is nothing to save.
	 *
	 * @param \yii\base\Model $model the form model of the action
	 * @param \yii\base\Model[] $models filled with one model per row, in the
	 *        posted order
	 * @param array $relations_in_form the ones of the single form, as returned
	 *        by findRelationsInForm()
	 */
	public function loadModels($model, &$models, array $relations_in_form = []): bool
	{
		$models = [];
		$rows = $this->request->post($model->formName());
		if ($rows === null) {
			return false;
		}
		$model_class = get_class($model);
		foreach ((array) $rows as $row) {
			if (!is_array($row)) {
				continue;
			}
			$row_model = new $model_class();
			$row_model->loadAll([$row_model->formName() => $row], $relations_in_form);
			$models[] = $row_model;
		}
		return true;
	}

	/**
	 * Validates every model of a multiple form.
	 *
	 * Without short circuit on purpose: the form has to show at once everything
	 * that is wrong, not only the first row that fails.
	 *
	 * @param \yii\base\Model[] $models
	 * @param mixed $attribute_names the ones to validate, all of them when null
	 */
	static public function validateModels(array $models, $attribute_names = null): bool
	{
		$valid = true;
		foreach ($models as $model) {
			$valid = $model->validate($attribute_names) && $valid;
		}
		return $valid;
	}

	// mainly for breadcrumbs
	// Gets the whole request path, not this controllers path
	public function getBaseRoute($model = null): string
	{
		$ret = '';
		if ($this->module instanceof \yii\base\Application) {
			$ret = '';
		} else if (static::$_prefix) {
			$ret = '/' . static::$_prefix;
		} else {
			$ret = '/' . $this->module->getUniqueId();
		}
		if ($model) {
			$ret .= '/' . $model->controllerName();
		}
		return $ret;
	}

	protected function getResultMessage(string $action_id): string
	{
		switch( $action_id) {
		case 'update':
			return self::MSG_UPDATED;
		case 'create':
			return self::MSG_CREATED;
		case 'delete':
			return self::MSG_DELETED;
		case 'duplicate':
			return self::MSG_DUPLICATED;
		case 'error_delete':
			return self::MSG_ERROR_DELETE;
		case 'error_delete_integrity':
			return self::MSG_ERROR_DELETE_INTEGRITY;
		case 'access_denied':
			return self::MSG_ACCESS_DENIED;
		case 'model_not_found':
			return self::MSG_NOT_FOUND;
		case 'used_in_relation':
			return self::MSG_ERROR_DELETE_USED_IN_RELATION;
		default:
			return self::MSG_NO_ACTION;
		}
	}

	protected function addSuccessFlashes(string $action_id, $model, ?string $success_message = null): void
	{
		if ($success_message !== false) { // discard all messages
			if (!$success_message) {
				if (!$model->hasSuccesses()) {
					$success_messages = [ 'model' => $model->t('churros', $this->getResultMessage($action_id)) ];
				} else {
					$success_messages = $model->getSuccessSummary(true);
				}
				foreach ($success_messages as $success_message) {
					Yii::$app->session->addFlash('success', $success_message);
				}
			} else {
				Yii::$app->session->addFlash('success', $success_message);
			}
		}
	}

	protected function addErrorFlashes($model, ?string $error_message = null): void
	{
		if ($error_message !== false) { // discard all messages
			if (!$error_message) {
				$errors = [];
				foreach($model->getErrors() as $error_fld => $error_msgs) {
					foreach ($error_msgs as $error) {
						$errors[] = $error;
					}
				}
				if (count($errors)) {
					Yii::$app->session->addFlash('error', implode("<br/>\n",$errors));
				}
			} else {
				Yii::$app->session->addFlash('error', $error_message);
			}
		}
	}

	protected function addWarningFlashes($model, ?string $warning_message = null): void
	{
		if ($warning_message !== false) { // discard all messages
			if (!$warning_message) {
				$warnings = [];
				foreach($model->getWarnings() as $warning_fld => $warning_msgs) {
					foreach ($warning_msgs as $warning) {
						$warnings[] = $warning;
					}
				}
				if (count($warnings)) {
					Yii::$app->session->addFlash('warning', implode("<br/>\n",$warnings));
				}
			} else {
				Yii::$app->session->addFlash('warning', $warning_message);
			}
		}
	}

	protected function findViewFile($view)
	{
		if (strncmp($view, '@', 1) === 0) {
			// e.g. "@app/views/main"
			$file = Yii::getAlias($view);
		} elseif (strncmp($view, '//', 2) === 0) {
			// e.g. "//layouts/main"
			$file = Yii::$app->getViewPath() . DIRECTORY_SEPARATOR . ltrim($view, '/');
		} elseif (strncmp($view, '/', 1) === 0) {
			// e.g. "/site/index"
			$file = $this->module->getViewPath() . DIRECTORY_SEPARATOR . ltrim($view, '/');
		} else {
			$file = $this->module->getViewPath() . DIRECTORY_SEPARATOR . $this->id . DIRECTORY_SEPARATOR . $view;
		}
		if (pathinfo($file, PATHINFO_EXTENSION) === '') {
			$file .= '.php';
		}
		if (!is_file($file)) {
			return null;
		} else {
			return $file;
		}
	}

	public function addParamsToUrl($url, $params)
    {
        if ($params === null) {
            $request = Yii::$app->getRequest();
            $params = $request instanceof Request ? $request->getQueryParams() : [];
        }
        $params[0] = $url;
        return Url::to($params);
    }

    public function genHierarchyBreadCrumbs(string $scenario, $model, array $models_hierarchy, array $viewParams = []): array
	{
		$breadcrumbs = [];
		$bread_model = $model;
		$master_models = [];
		$last_model_class = '';
		foreach (array_reverse($models_hierarchy) as $hierarchy_model_name => $hierarchy_relation_name) {
			if ($hierarchy_model_name === $model->getModelInfo('model_name')) {
				$last_model_class = $hierarchy_model_name;
				$master_models[] = $model;
				continue;
			}
			if ($last_model_class === '') {
				unset($models_hierarchy[$hierarchy_model_name]);
				continue;
			}
			if ($bread_model = $bread_model->$hierarchy_relation_name) {
				$master_models[] = $bread_model;
			} else {
				break;
			}
		}
		$prefix = '';
		for ($nbc = count($master_models) - 1; $nbc >= 0; $nbc--) {
			$master_model = $master_models[$nbc];
			$bc = $this->modelBreadCrumbs($master_model, $scenario, $prefix,
				$viewParams['permissions'] ?? [],
				($viewParams['breadcrumbs']['action_title'] ?? true) ? $nbc === 0 : false);
			$url = $bc[1]['url'] ?? null;
			if (is_array($url) && $nbc > 0) {
				$pk = $master_model->getPrimaryKey(true);
				$prefix = $this->getBaseRoute($master_model) . '/' . implode('/', $pk) . '/';
			}
			$breadcrumbs = array_merge($breadcrumbs, $bc);
		}
		if ($viewParams['breadcrumbs']['action_title'] ?? false) {
			$breadcrumbs['last'] = [ 'label' => $viewParams['breadcrumbs']['action_title'] ];
		} else if (count($breadcrumbs) !== 0 && !array_key_exists('last', $breadcrumbs)) {
			$breadcrumbs['last'] = array_pop($breadcrumbs);
		}
		return $breadcrumbs;
	}

	/**
	 * Breadcrumbs for only one model, taking into account a prefix for:
	 * a) the parent on a hiearchy
	 * b) the parent in a master/detail
	 */
 	public function modelBreadCrumbs($model, string $scenario, string $prefix,
		array|bool $permissions = [], bool $last_one = false): array
	{
		$breadcrumbs = [];
		if ($prefix === '') {
			$prefix = $this->getBaseRoute() . '/';
		}
		$prefix .= $model->controllerName(). '/';
		$index_bc = [
			'label' => StringHelper::mb_ucfirst($model->getModelInfo('title_plural')),
		];
		if (FormHelper::hasPermission($permissions, 'index')) {
			$index_bc['url'] = [ $prefix . 'index'];
		}
		$breadcrumbs[] = $index_bc;
		if (!$model->getIsNewRecord()) {
			$keys = $model->getPrimaryKey(true);
			$keys[0] = $prefix . 'view';
			$view_bc = [
				'label' => $model->recordDesc('short', 25)
			];
			$view_bc['url'] = $keys;
			// if (!$last_one) {
			// } else if ($scenario !== 'view' && FormHelper::hasPermission($permissions, 'view')) {
			// 	$view_bc['url'] = $keys;
			// }
			$breadcrumbs[] = $view_bc;
		}
		return $breadcrumbs;
	}

	/**
	 * $controllerPermissions is also declared in controllers that are NOT
	 * rbac (e.g. access_filters: ['module']), with permission names that do
	 * not need to be registered as auth_item for that user (their real access
	 * comes from the bare module role, not from that permission). The real
	 * `can()` was tried in f935bff3 and reverted the same day in
	 * ce9ca912 ("reverted checking user permissions in ControllerTrait"): with
	 * it, users with legitimate access had buttons/breadcrumbs hidden as soon
	 * as their role did not exactly match the declared name. That is why this
	 * is only informative for rendering UI (see resolvePermissions()),
	 * never access control — that is done by AccessControl/ModuleRbacAccessRule
	 * in the behaviors() itself, or by an explicit `Yii::$app->user->can()` in
	 * the action. Do not reactivate the check below without resolving that
	 * mismatch first.
	 */
	protected function userPermissions(): array|bool
	{
		$ret = [];
		foreach ($this->controllerPermissions as $kap => $action_permissions) {
			foreach ((array)$action_permissions as $action_permission) {
				// if (!\Yii::$app->get('user', false) || \Yii::$app->get('user')?->can($action_permission)) {
					$ret[$kap] = true;
			}
		}
		return array_keys($ret);
	}

	protected function resolvePermissions(...$arrays): array|bool
	{
		$ret = $this->userPermissions();
		if ($ret === false) {
			return false;
		} else if ($ret === true) {
			$ret = array_unique(
				array_merge(...array_values($this->controllerPermissions))
			);
		}
		foreach ($arrays as $array) {
			if ($array === false) {
				return [];
			} elseif ($array === true) {
				continue;
			} elseif (is_array($array) && !empty($array)) {
				if ($ret === true) {
					$ret = $array;
				} else {
					$ret = array_intersect($ret, $array);
				}
			}
		}
		return $ret;
	}

	/**
	 * Override to adjust the _v param
	 */
	protected function changeSplitParams(array $params, array $values, string $field, array $forms): array
	{
		foreach ($forms as $kf =>$form) {
			$frm_name = '_' . $this->action->id . '_' . strtolower($values[$field]);
			if ($form[0] === $frm_name || $kf === $frm_name) {
				$params['_v'] = $kf;
				break;
			}
		}
		return $params;
	}

	protected function extractAction(string $url): string
	{
		$url_parts = parse_url($url);
		if (!empty($url_parts['path'])) {
			$path_parts = explode('/', $url_parts['path']);
			return array_pop($path_parts);
		}
		return '';
	}

	public function modelSuccessAjaxResponse($model, string|bool|null $success_message, array $params = []): array
	{
		if ($success_message !== false) {
			$success_messages = array_values(
				array_merge(
					['model' => $success_message ?: $model->t('churros', $this->getResultMessage($this->action->id))],
					$this->model->getSuccessSummary(true))
				);
		} else {
			$success_messages = [];
		}
		return array_merge([
			'result' => 'success',
			'model' => $model->getAttributes(),
			'success' => $success_messages,
			'warning' => $model->getWarningSummary(true),
		], $params);
	}

	public function modelErrorAjaxResponse($model, string|bool|null $error_message, array $params = []): array
	{
		if ($error_message !== false) {
			$error_messages = array_values(
				array_merge(
					['model' => $error_message ?: $model->t('churros', $this->getResultMessage($this->action->id))],
					$this->model->getErrorSummary(true))
				);
		} else {
			$error_messages = [];
		}
		return array_merge([
			'result' => 'error',
			'model' => $model->getAttributes(),
			'error' => $error_messages,
			'warning' => $model->getWarningSummary(true),
		], $params);
	}


	public function relationsToDelete(array $relations_behaviors): array
	{
		$ret = [];
		foreach ($relations_behaviors as $rel_name => $rel_beh) {
			if ($rel_beh === 'delete') {
				$ret[] = $rel_name;
			}
		}
		return $ret;
	}

	public function restrictedDelete(array $relations_behaviors): bool
	{
		$ret = true;
		foreach ($relations_behaviors as $rel_name => $rel_beh) {
			if ($rel_beh === 'restrict') {
				if ($this->model->usedInRelation($rel_name)) {
					$this->model->addError($rel_name,
						$this->model->t('churros', $this->getResultMessage('used_in_relation'),
						[ 'relation_title' => $this->model->getAttributeLabel($rel_name) ]));
					$ret = false;
				}
			}
		}
		return $ret;
	}

} // trait
