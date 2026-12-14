<?php

namespace santilin\churros\json;

use Yii;
use yii\helpers\{StringHelper,Url};
use yii\filters\VerbFilter;
use yii\web\{HttpException,NotFoundHttpException};
use yii\base\{InvalidArgumentException,ErrorException};
use santilin\churros\ControllerTrait;
use santilin\churros\helpers\{AppHelper,FormHelper};

/**
 * CrudController implements the CRUD actions for yii2 models
 *
 * There is no MasterModel
 */
class JsonController extends \yii\web\Controller
{
	use \santilin\churros\ControllerTrait;

	public $model = null;
	protected static string $_model_name; // to be overrided
	protected $root_model = false;
	protected $_root_id = null;
	protected $_path = null;
	protected $root_json_field = null;

 	/** @var The start of the json path in the current url. If null, the url is substracted the root part */
	protected $_path_start = null;

	/**
	 * The part of the url that comes before the json path, when it cannot be read off the
	 * request because this controller is not the one answering it. @see setRootModel()
	 */
	protected ?string $_route_prefix = null;

	const MSG_DEFAULT = 'The action on {la} {title} <a href="{record_url}">{record_medium}</a> has been successful.';
	const MSG_NO_ACTION = 'The action on {La} {title} <a href="{record_url}">{record_medium}</a> has been successful.';
	const MSG_CREATED = '{La} {title} <a href="{record_url}">{record_medium}</a> has been successfully created.';
	const MSG_UPDATED = '{La} {title} <a href="{record_url}">{record_medium}</a> has been successfully updated.';
	const MSG_DELETED = '{La} {title} <strong>{record_medium}</strong> has been successfully deleted.';
	const MSG_ERROR_DELETE = 'There has been an error deleting {la} {title} <a href="{record_url}">{record_medium}</a>';
	const MSG_DUPLICATED = '{La} {title} <a href="{record_url}">{record_medium}</a> has been successfully duplicated.';
	const MSG_ERROR_DELETE_INTEGRITY = 'Unable to delete {la} {title} <a href="{record_url}">{record_medium}</a> because it has related data.';
	const MSG_ERROR_DELETE_USED_IN_RELATION = 'Unable to delete {la} {title} <a href="{record_url}">{record_medium}</a> because it is related to at least one {relation_title}.';
	const MSG_ACCESS_DENIED = 'Access denied to this {title}.';
	const MSG_NOT_FOUND = '{Title} with path {path}/{id} not found.';

	/**
	 * An array of extra params to pass to the views
	 */
	protected function changeActionParams(array $actionParams, string $action_id, $model): array
	{
		return $actionParams;
	}

	public function behaviors()
	{
		$ret = [];
		$ret['verbs'] = [
			'class' => VerbFilter::className(),
			'actions' => [
				'delete' => ['post'],
			],
		];
		// Auth behaviors must be set on descendants of this controller
		return array_merge($ret, parent::behaviors());
	}

	public function beforeAction($action)
	{
        if (count($_POST) === 0 && count($_FILES) === 0 && isset($_SERVER['CONTENT_TYPE'])
			&& substr($_SERVER['CONTENT_TYPE'], 0, 19) === 'multipart/form-data') {
			if ($this->request->getMethod() === 'POST' && isset($_SERVER['CONTENT_LENGTH'])) {
				if (intval($_SERVER['CONTENT_LENGTH']) > 0) {
					Yii::$app->session->addFlash('error', strtr(Yii::t('churros', 'PHP discarded POST data because of request exceeding either post_max_size={post_size} or upload_max_filesize={upload_size}'), ['{post_size}' => ini_get('post_max_size'), '{upload_size}' => ini_get('upload_max_filesize')]));
					$this->redirect(Yii::$app->request->referrer ?: Yii::$app->homeUrl);
					return false;
				}
			}
        }
        if (YII_ENV_TEST && $action->id === "delete") {
			$this->enableCsrfValidation = false;
		}
		$this->getRootModel();
        return parent::beforeAction($action);
	}

	/**
	 * Lists all models.
	 * @return mixed
	 */
	public function actionIndex()
	{
		$params = Yii::$app->request->queryParams;
		// An index lists a collection, so its json path has to end with the json
		// path of this model: `models`, `models/Foo/fields`... A path ending in an
		// element, as `models/Foo` does, used to render the keys of that element as
		// if they were rows of the grid instead of failing.
		// Only this entry point is checked: indexDetails() builds its grids from the
		// master model's path, which does end in an element.
		$json_path = static::$_model_name::jsonPath();
		$path = $this->getPath();
		if ($path !== $json_path && !str_ends_with($path, '/' . $json_path)) {
			throw new NotFoundHttpException(Yii::t('churros',
				"'{path}' is not a list of {items}", [
					'path' => $path, 'items' => $json_path ]));
		}
		$searchModel = $this->createSearchModel($this->getPath());
		if ($searchModel === null) {
			$searchModel = $this->createSearchModel($this->getPath(), static::$_model_name . '_Search');
		}
		if (!$searchModel) {
			throw new InvalidArgumentException("No searchModel found for " . $this->id . " controller");
		}
		$params['permissions'] = $this->resolvePermissions($params['permissions'] ?? []);
		$params = $this->changeActionParams($params, 'index', $searchModel);
		return $this->render('index', [
			'searchModel' => $searchModel,
			'indexParams' => $params,
			'indexGrids' => [ '_grid' => [ '_grid', '', null, [], [], [] ] ]
		]);
	}

	/**
	 * @param array $params 'permissions' => parent permissions
	 */
	public function indexDetails($master, string $relation_name, string $view, array $params,
								 $previous_context = null, ?string $search_model_class = null)
	{
		$params['permissions'] = $this->resolvePermissions();
		$this->action = $this->createAction($previous_context->action->id);
		$detail = $this->createSearchModel($master->getPath(), "$search_model_class{$view}_Search");
		if (!$detail) {
			$detail = $this->createSearchModel($master->getPath(), "{$search_model_class}_Search");
		}
		if (!$detail) {
			$detail = $this->createSearchModel($master->getPath());
		}
		if (!$detail) {
			throw new \Exception("No {$search_model_class}_Search nor $search_model_class{$view}_Search class found in CrudController::indexDetails");
		}
		$detail->setPath($detail->getPath() . '/' . $detail->jsonPath());
		// There is no need to link master and details here
		$params['master'] = $master;
		$params['embedded'] = true;
		$params['previous_context'] = $previous_context;
		$this->layout = false;
		return $this->render($view, [
			'searchModel' => $detail,
			'indexParams' => $this->changeActionParams($params, 'index', $detail),
			'indexGrids' => [ '_grid' => [ '', null, [], [] ] ],
			'gridName' => $view,
		]);
	}

	/**
	 * Displays a single model.
	 * @param integer $id
	 * @return mixed
	 */
	public function actionView($id)
	{
		$params = Yii::$app->request->queryParams;
		$params['permissions'] = $this->resolvePermissions($params['permissions'] ?? []);
		$this->model = $this->findModel($this->getPath(), $id, 'view', $params);
		return $this->render('view', [
			'model' => $this->model,
			'viewViews' => [ [ '_view', null, null, [], [] ] ],
			'viewParams' => $this->changeActionParams($params, 'view', $this->model)
		]);
	}

	/**
	 * Creates a new model.
	 * @return mixed
	 */
	public function actionCreate()
	{
		$req = Yii::$app->request;
		$params = array_merge($req->get(), $req->post());
		$params['permissions'] = $this->resolvePermissions($params['permissions'] ?? []);
		$this->model = $this->findFormModel($this->getPath(), null, null, 'create', $params);
		$this->model->scenario = 'create';
		if ($this->model->loadAll($params, static::findRelationsInForm($params))) {
			$this->model->setIsnewRecord(true);
			if ($this->model->validate() && $this->model->save(false)) {
				if ($req->getIsAjax()) {
					Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
					return ['model' => $this->model->getAttributes(), 'success' => $this->model->getSuccesses()];
				}
				$this->addSuccessFlashes('create', $this->model);
				$this->addWarningFlashes($this->model);
				return $this->redirect($this->returnTo(null, 'create', $this->model));
			}
		}
		if ($req->isPost) {
			// A save that failed without adding an error would redisplay the form with
			// nothing to explain it, which is how a silent `return false` in the writing
			// layer looks from the browser.
			if (!$this->model->hasErrors()) {
				$this->model->addError('_save', $this->model->t('churros',
					'The changes could not be saved'));
			}
			$this->addErrorFlashes($this->model);
		}
		return $this->render('create', [
			'model' => $this->model,
			'action_title' => Yii::t('churros', 'Create'),
			'viewForms' => [ [ '_form', null, null, [], [] ] ],
			'formParams' => $this->changeActionParams($params, 'create', $this->model)
		]);
	}

	/**
	 * Creates a new model by another data,so user don't need to input all field from scratch.
	 *
	 * @param mixed $id
	 * @return mixed
	 */
	public function actionDuplicate($id)
	{
		$req = Yii::$app->request;
		$params = array_merge($req->get(), $req->post());
		$params['permissions'] = $this->resolvePermissions($params['permissions'] ?? []);
		$this->model = $this->findFormModel($this->getPath(), $id, null, 'duplicate', $params);
		$this->model->setDefaultValues(); // duplicating
		$this->model->scenario = 'duplicate';
		if ($this->model->loadAll($params, static::findRelationsInForm($params))) {
			$this->model->setIsNewRecord(true);
			if ($this->model->validate() && $this->model->save(false)) {
				if ($req->getIsAjax()) {
					Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
					return ['model' => $this->model->getAttributes(), 'success' => $this->model->getSuccesses()];
				}
				$this->addSuccessFlashes('duplicate', $this->model);
				$this->addWarningFlashes($this->model);
				return $this->redirect($this->returnTo(null, 'duplicate', $this->model));
			}
		}
		if ($req->isPost) {
			// A save that failed without adding an error would redisplay the form with
			// nothing to explain it, which is how a silent `return false` in the writing
			// layer looks from the browser.
			if (!$this->model->hasErrors()) {
				$this->model->addError('_save', $this->model->t('churros',
					'The changes could not be saved'));
			}
			$this->addErrorFlashes($this->model);
		}
		return $this->render('duplicate', [
			'model' => $this->model,
			'viewForms' => [ [ '_form', null, null, [], [] ] ],
			'formParams' => $this->changeActionParams($params, 'duplicate', $this->model)
		]);
	}

	/**
	 * Updates an existing model.
	 * If update is successful, the browser will be redirected to the 'view' page.
	 * @param integer $id
	 * @return mixed
	 */
	public function actionUpdate($id)
	{
		$req = Yii::$app->request;
		$params = array_merge($req->get(), $req->post());
		$params['permissions'] = $this->resolvePermissions($params['permissions'] ?? []);
		$this->model = $this->findFormModel($this->getPath(), $id, null, 'update', $params);
		if ($this->model->loadAll($params, static::findRelationsInForm($params)) && $req->isPost) {
			if ($this->model->validate() && $this->model->save(false)) {
				if ($req->getIsAjax()) {
					Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
					return ['model' => $this->model->getAttributes(), 'success' => $this->model->getSuccesses()];
				}
				$this->addSuccessFlashes('update', $this->model);
				$this->addWarningFlashes($this->model);
				return $this->redirect($this->returnTo(null, 'update', $this->model));
			}
		}
		if ($req->isPost) {
			// A save that failed without adding an error would redisplay the form with
			// nothing to explain it, which is how a silent `return false` in the writing
			// layer looks from the browser.
			if (!$this->model->hasErrors()) {
				$this->model->addError('_save', $this->model->t('churros',
					'The changes could not be saved'));
			}
			$this->addErrorFlashes($this->model);
		}
		return $this->render('update', [
			'model' => $this->model,
			'viewForms' => [ [ '_form', null, null, [], [] ] ],
			'formParams' => $this->changeActionParams($params, 'update', $this->model)
		]);
	}

	/**
	 * Deletes an existing model.
	 * @param string $path
	 * @return mixed
	*/
	public function actionDelete(string $id)
	{
		$this->model = $this->findFormModel($this->getPath(), $id, null, 'delete');
		try {
			if ($this->model->delete()) {
				if (Yii::$app->request->getIsAjax()) {
					Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
					return ['model' => $this->model->getAttributes(), 'success' => $this->model->getSuccesses()];
				}
				$this->addSuccessFlashes('delete', $this->model);
				$this->addWarningFlashes($this->model);

				return $this->redirect($this->returnTo(null, 'delete', $this->model));
			} else {
				Yii::$app->session->addFlash('error', $this->model->t('churros', $this->getResultMessage('error_delete')));
			}
		} catch (\yii\db\IntegrityException $e) {
			$this->model->addError('delete', $this->model->t('churros',
				$this->getResultMessage('error_delete_integrity')));
		} catch (\yii\web\ForbiddenHttpException $e) {
			$this->model->addError('delete', $this->model->t('churros',
				$this->getResultMessage('error_delete')));
		}
		$this->addErrorFlashes($this->model);
		return $this->redirect($this->returnTo(null, 'delete_error', $this->model));
	}

	/**
	 * Export model information into PDF format.
	 * @param integer $id
	 * @return mixed
	 */
	public function actionPdf($id)
	{
		$params = Yii::$app->request->queryParams;
		$this->model = $this->findModel($id, $params);
		if (YII_DEBUG) {
            Yii::$app->getModule('debug')->instance->allowedIPs = [];
        }
		// https://stackoverflow.com/a/54568044/8711400
		$content = $this->renderAjax('_pdf', [
			'model' => $this->model,
			'viewParams' => $this->changeActionParams($params, 'pdf', $this->model)
		]);
		$methods = [];
		$margin_header = AppHelper::yiiparam('pdfMarginHeader', 15);
		$margin_footer = AppHelper::yiiparam('pdfMarginFooter', 15);
		$margin_top = AppHelper::yiiparam('pdfMarginTop', 20);
		$margin_bottom = AppHelper::yiiparam('pdfMarginBottom', 20);
		if ($this->findViewFile('_pdf_header')) {
			$header_content = $this->renderPartial('_pdf_header', ['model'=>$this->model]);
			// h:{00232}
			if (strncmp($header_content,'h:{',3) === 0) {
				$margin_top = intval(substr($header_content,3,5));
				$header_content = substr($header_content,9);
			}
			$methods['setHeader'] = $header_content;
		} else {
			$methods['setHeader'] = date('Y-m-d H:i') . '|'
				. $this->model->getModelInfo('title') . '|' . Yii::$app->name . ' - {PAGENO}';
		}
		if ($this->findViewFile('_pdf_footer')) {
			$methods['setFooter'] = $this->renderPartial('_pdf_footer', ['model'=>$this->model]);
		}
		$pdf = new \kartik\mpdf\Pdf([
			'mode' => \kartik\mpdf\Pdf::MODE_CORE,
			'format' => \kartik\mpdf\Pdf::FORMAT_A4,
			'orientation' => \kartik\mpdf\Pdf::ORIENT_PORTRAIT,
			'destination' => \kartik\mpdf\Pdf::DEST_BROWSER,
			'marginHeader' => $margin_header, // Margin from top of page
			'marginFooter' => $margin_footer, // Margin from bottom of page
			'marginTop' => $margin_top, // Margin from top of page to content
			'marginBottom' => $margin_bottom, // $margin_footer,
			'content' => $content,
			'cssFile' => '@vendor/kartik-v/yii2-mpdf/src/assets/kv-mpdf-bootstrap.min.css',
			'cssInline' => file_get_contents(Yii::getAlias('@app') . '/web/css/print.css'),
			'options' => ['title' => $this->model->recordDesc()],
			'methods' => $methods,
		]);
		return $pdf->render();
	}

	/**
	 * @param string $to can be parent.action or action
	 */
	protected function returnTo(array|string|null $to, string $from, $model, array $redirect_params = []): string|array
	{
		if ($to === 'referrer') {
			$to = Yii::$app->request->getReferrer();
			if ($to !== null && $to !== '') {
				return $to;
			}
			$to = '';
		}
		if ($to === 'returnTo' || $to === [] || $to === '' || $to === null) {
			$request_to = $this->request->get('returnTo');
			if ($request_to === null || $request_to === '') {
				$request_to = $this->request->post('returnTo');
			}
			if ($request_to !== null && $request_to !== '') {
				return $request_to;
			}
			$form_success_url = $this->request->post('_form_successUrl');
			if ($form_success_url !== null && $form_success_url !== '') {
				return $form_success_url;
			}
			switch ($from) {
				case 'create':
					if ($this->request->post("_and_create") === '1') {
						$to = 'create';
					} else {
						$to = 'view';
					}
					break;
				case 'duplicate':
					if ($this->request->post("_and_create") === '1') {
						$to = 'duplicate';
					} else {
						$to = 'view';
					}
					break;
				case 'update':
					$to = 'view';
					break;
				case 'delete':
				case 'delete_error':
					$to = 'view';
					break;
				case 'view':
					$to = 'view';
					break;
				case 'index':
				case '':
					$to = 'index';
					break;
				default:
					$to = $from;
			}
		} else {
			if (is_array($to)) {
				return array_merge($to, $redirect_params);
			}
			if (!empty(parse_url($to, PHP_URL_SCHEME))) {
				return $to;
			}
		}
		if (is_string($to) && $to !== '' && $to[0] === '/') {
			$redirect_params[0] = $to;
		} else {
			list($to_model, $to_action) = AppHelper::splitString($to, '.');
			if ($to_model) {
				if ($to_model === 'parent') {
					if ($model->getParentModel()) {
						$model = $model->getParentModel();
						if ($to_action === 'index') {
							\Yii::warning("parent.index has no sense here");
							$to_action = 'view';
						}
					} else {
						$to_model = 'model';
						$to_action  = 'index';
					}
				} else if ($to_model !== 'model') {
					$model = $model->loadRelatedModels($to_model);
				}
			}
			switch($to_action) {
				case 'view':
				case 'update':
				case 'duplicate':
					$redirect_params = array_merge($redirect_params, [ 'id' => $model->getPrimaryKey()]);
					// no break
				case 'create':
					if (isset($_REQUEST['_form_cancelUrl'])) {
						$redirect_params['_form_cancelUrl'] = $_REQUEST['_form_cancelUrl'];
					}
					break;
				case 'index':
					// $to_action = 'view';
					break;
				default:
					$redirect_params = array_merge($redirect_params, [ 'id' => $model->getPrimaryKey()]);
			}
			$redirect_params[0] = $this->getActionRoute($to_action, $model);
		}
		if (!array_key_exists('sort', $redirect_params) && !empty($_REQUEST['sort'])) {
			$redirect_params['sort'] = $_REQUEST['sort'];
		}
		if ($this->getRootModel()) { // Hasta aquí, idéntica a CrudController::returnTo.
			$redirect_params['root_model'] = basename(str_replace('\\', '/', get_class($this->getRootModel())));
			$redirect_params['root_id'] = $this->getRootModel()->getPrimaryKey();
			$redirect_params['root_field'] = $this->root_json_field;
		}
		return $redirect_params;
	}

	/**
	 * @param $master_model not used, for compatibility with CrudController
	 */
	public function getActionRoute(string|array|null $action_id, $model, $master_model = null): string
	{
		$prefix = $this->_route_prefix ?? $this->getRoutePrefix($this->getPath(), false);
		if (is_array($action_id)) {
			$path_parts = array_filter($model->pathParts());
			if ((count($path_parts) % 2) === 0) {
				array_pop($path_parts);
			}
			$action_id[0] = $prefix . '/' . implode('/', $path_parts) . '/' . $action_id[0];
			$route = Url::to($action_id);
		} else {
			$route = $prefix . $model?->getPath();
			if ($action_id === 'index') {
				$route = AppHelper::removeLastWord($route, '/') . '/index';
			} else if ($action_id) {
				$route .= "/$action_id";
			}
		}
		return $route;
	}


	// Ajax
	public function actionAutocomplete(array $fields)
	{
		Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
		$ret = [];
		static $clientIdGetParamName = 'query';
		$value = $_GET[$clientIdGetParamName];
		$searchModel = $this->createSearchModel();
		$query = $searchModel->find();
		foreach ($fields as $field) {
			$query->orWhere( [ "like", $field, $value  ] );
		}
		foreach( $query->all() as $record) {
			$ret[] = [ 'id' => $record->id, 'value' => $record->recordDesc('long') ];
		}
		echo json_encode($ret);
	}

	// Ajax
	public function actionRawModel($id)
	{
		Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
		$params = Yii::$app->request->queryParams;
		$this->model = $this->findModel($id, $params);
		if ($this->model) {
            return json_encode($this->model->getAttributes());
        } /// @todo else
	}

	/**
	 * Generic ajax endpoint for widgets that need `{value: label}` suggestions for a
	 * field (e.g. {@see \app\widgets\InputList}): builds a model scoped to the current
	 * path -so relation/parent-chain based custom values resolve the same as in the
	 * form- and delegates to its `handyFieldValues()`/`customFieldValues()`.
	 *
	 * @param string $fldname the field to get values for, usually from a `fldname` GET param
	 */
	public function actionFieldValues(string $fldname, ?string $model_name = null)
	{
		Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
		$params = Yii::$app->request->queryParams;
		if ($model_name === null) {
			$model_name = $this::$_model_name;
		}
		$model = new $model_name();
		$model->setPath($this->_path);
		return $model->handyFieldValues($fldname,
			$params['format'] ?? null,
			$params['model_format'] ?? null,
			$params['scope'] ?? null,
			$params['filter_fields'] ?? null) ?? [];
	}

	public function getPath()
	{
		if (!$this->_path) {
			throw new \yii\base\UserException("No path defined");
		}
		return $this->_path;
	}

	public function getMasterModel()
	{
		return $this->getRootModel();
	}

	/**
	 * The root model normally comes from the route (`root_model`/`root_id`). A controller
	 * created on the fly to render one of its grids inside another module's view has no
	 * such route, so it has to be told.
	 */
	public function setRootModel(JsonModelable $root_model, string $path = ''): void
	{
		$this->root_model = $root_model;
		// getRootModel() is also where _path is derived from the request uri, and setting
		// the model short-circuits it, so the json path has to come in with it.
		$this->_path = $path;
		// getRoutePrefix() recovers the prefix by locating the json path inside the request
		// uri, which only holds while this controller is the one answering the request.
		// Rendered from another controller's view there is nothing to find and the prefix
		// comes out empty, so build it the way the url rules read it back:
		// <module>/<root_model>/<root_id>/<json path>. The module is what groups the url
		// rules, so it is what gives the first segment; getBaseRoute() is for breadcrumbs
		// and applications do override it to point somewhere else.
		$this->_route_prefix = ($this->module instanceof \yii\base\Application
				? '' : '/' . $this->module->getUniqueId())
			. '/' . $root_model->controllerName() . '/' . $root_model->getPrimaryKey();
	}

	public function getRootModel(bool $force = false)
	{
		if ($this->root_model !== false) {
			return $this->root_model;
		}
		$req = Yii::$app->request;
		$this->_root_id = $req->post('root_id') ?: $req->get('root_id');
		$root_model_name = $req->post('root_model') ?: $req->get('root_model');
		if ($root_model_name !== '') {
			$root_model_name = 'app\\models\\'. AppHelper::camelCase($root_model_name);
		}
		if ($this->_root_id !== null) {
			$this->root_json_field = $req->post('root_jf')?:$req->get('root_jf')?:'json';
			$this->root_model = $root_model_name::findOne($this->_root_id);
			if ($this->root_model === null) {
				throw new NotFoundHttpException(Yii::t('churros',
					"The root json record for '{model}' does not exist", ['model' => $root_model_name]));
			} else {
				$this->root_model->loadRootJson(1, true /*force*/);
			}
		}
		$this->_path = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
		if ($this->_path) {
			$pos_path = false;
			if ($this->_path_start) {
				$pos_path = strpos($this->_path, "/{$this->_path_start}/");
			}
			// Remove root model part
			if ($pos_path === false) {
				if ($root_model_name !== '') {
					$root_controller = $root_model_name::getModelInfo('controller_name');
					$pos_path = strpos($this->_path, "/$root_controller/");
					if ($pos_path !== false) {
						$pos_path += strlen("/$root_controller/") + 1;
						while ($pos_path < strlen($this->_path) && $this->_path[$pos_path] !== '/') {
							$pos_path++;
						}
					}
				}
			}
			if ($pos_path !== false) {
				$this->_path = substr($this->_path, $pos_path);
			}
			if ($this->action) {
				// Remove action part to get only the json path
				$suffix = '/' . $this->action->id;
				$suffixLen = strlen($suffix);
				if (str_ends_with($this->_path, $suffix)) {
					$this->_path = substr($this->_path, 0, -$suffixLen);
				}
			}
		}
		return $this->root_model;
	}

	/**
	 * @todo @param $context
	 */
	public function genBaseBreadCrumbs(string $action_id, $model, array $view_params = []): array
	{
		$scenario = $model->scenario ?: $action_id;
		$permissions = $view_params['permissions'] ?? true;
		$breadcrumbs = [];
		$master = $this->getMasterModel();
		if ($master) {
			$prefix = '/prj/project/';
			$breadcrumbs['root'] = [
				'label' => StringHelper::mb_ucfirst($master->getModelInfo('title_plural')),
				'url' => [ $prefix . 'index']
			];
			$keys = $master->getPrimaryKey(true);
			$keys[0] = $prefix;
			$master_keys = $keys;
			$master_keys[0] .= 'design';
			$breadcrumbs['app'] = [
				'label' => $master->recordDesc('short', 25),
				'url' => $master_keys
			];
		} else {
			if (FormHelper::hasPermission($permissions, 'index') && $scenario) {
				$breadcrumbs[] = [
					'label' =>  $model->getModelInfo('title_plural'),
					'url' => [ $this->id . '/index' ]
				];
			} else {
				$breadcrumbs[] = [
					'label' =>  $model->getModelInfo('title_plural'),
				];
			}
		}
		$keys[0] = '/app/project';
		$partial_path = Url::to($keys) . '/';
		$path_parts = $model->pathParts();
		for ($p=1; $p<count($path_parts); $p++) {
			$partial_path .= $path_parts[$p] . '/';
			$breadcrumbs[] = [
				'label' => $path_parts[$p],
 				'url' => $partial_path . ( ($p%2)? 'index' : 'view')
			];
		}
		return $breadcrumbs;
	}

	protected function linkToModel($model)
	{
		$pk = $model->getPrimaryKey();
		if (is_array($pk)) {
			$link = Url::to(array_merge([$this->getActionRoute('view', $model)], $pk));
		} else {
			$link = Url::to([$this->getActionRoute('view', $model), 'id' => $pk]);
		}
		return $link;
	}

	public function getRoutePrefix($route = null, bool $add_slash = true): string
	{
		if ($route === null) {
			$route = $this->model?->getParentModel()?->getPath()
				?: ($this->model?->getPath()
				?: Url::toRoute($this->id));
		}
		$request_url = $_SERVER['REQUEST_URI'];
		$route_pos = strpos($request_url, $route);
		$prefix = substr($request_url, 0, $route_pos);
		if ($add_slash) {
			if (substr($prefix, -1) !== '/') {
				$prefix .= '/';
			}
		}
		return $prefix;
	}

	// mainly for breadcrumbs
	// Gets the whole request path, not this controllers path
	public function getBaseRoute($model = null): string
	{
		$ret = '';
		if ($this->module instanceof \yii\base\Application) {
			$ret = '';
		} else {
			$ret = '/' . $this->module->getUniqueId();
		}
		if ($model) {
			$ret .= '/' . $model->controllerName();
		}
		return $ret;
	}


}
