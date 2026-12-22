<?php

namespace santilin\churros\helpers;

use Yii;
use yii\helpers\{ArrayHelper, Html, StringHelper, Url};
use yii\base\{InvalidArgumentException, InvalidConfigException};
use yii\bootstrap5\Modal;

class FormHelper
{
	// Breadcrumb styles
	public const BCS_STANDARD = 1;
	public const BCS_NO_HOME = 2;

	public const ALL_ROWS_PAGE_SIZE = 100000;

	public const VIEWS_NVIEW_PARAM = '_v';
	static private $tabindex = 0;
	static public $operators = [
		'=' => '=',
		'<>' => '<>',
		'START' => 'Comienza por', 'NOT START' => 'No comienza por',
		'LIKE' => 'Contiene', 'NOT LIKE' => 'No contiene',
		'<=' => '&lt;=',
		'>=' => '&gt;=',
		'>' => '&gt;',
		'<' => '&lt;',
		'IN' => '∈', 'NOT IN' => '∉',
	];
	static public $extra_operators = [
		'SELECT' => 'Valor(es) de la lista',
		'BETWEEN' => 'entre dos valores',
		'NOT BETWEEN' => 'no entre dos valores',
	];
	static public $operatorIcons = [
		'=' => '<i class="fas fa-equals"></i>',
		'<>' => '<i class="fas fa-not-equal"></i>',
		'START' => '<i class="fas fa-italic"></i>',
		'NOT START' => '<i class="fas fa-ban"></i>',
		'LIKE' => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16"><rect x="1" y="4" width="14" height="8" fill="none" stroke="currentColor" stroke-width="1.5" rx="1"/><rect x="5" y="6" width="6" height="4" fill="currentColor" rx="0.5"/></svg>',
		'NOT LIKE' => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16"><rect x="1" y="4" width="14" height="8" fill="none" stroke="currentColor" stroke-width="1.5" rx="1"/><rect x="5" y="6" width="6" height="4" fill="currentColor" rx="0.5"/><line x1="1" y1="1" x2="15" y2="15" stroke="currentColor" stroke-width="2"/></svg>',
		'<=' => '<i class="fas fa-less-than-equal"></i>',
		'>=' => '<i class="fas fa-greater-than-equal"></i>',
		'>' => '<i class="fas fa-greater-than"></i>',
		'<' => '<i class="fas fa-less-than"></i>',
		'IN' => '∈', 'NOT IN' => '∉',
	];

	static public function ti($inc=1)
	{
		static::$tabindex += $inc;
		return static::$tabindex;
	}

	static public function resetTabIndex($reset = 0)
	{
		static::$tabindex = $reset;
	}

	static public function extractFormName(array $views, int|string $_nv): string
	{
		if ($_nv === '' || $_nv === 'false') {
			$_nv = 0;
		}
		if (is_numeric($_nv)) {
			$_nv = (int) $_nv;
		} elseif (is_string($_nv)) {
			foreach ($views as $view_info) {
				$view = $view_info[0];
				if ($view === $_nv || AppHelper::lastWord($view, '/') === $_nv) {
					$form_class = $view_info[2];
					$form = new $form_class;
					return $form->formName();
				}
			}
			$_nv = 0;
		}
		if ($_nv > (count($views)-1)) {
			$_nv = 0;
		}
		foreach($views as $kv => $view_info) {
			if ($_nv-- === 0) {
				$form_class = $view_info[2];
				$form = new $form_class;
				return $form->formName();
			}
		}
		return '';
	}


	/// @return [ view_name, title, search_model, scopes, permissions ]
	static public function gridFromRequest(array $views, array $params): array
	{
		$_nv = $params[self::VIEWS_NVIEW_PARAM] ?? 0;
		if ($_nv === '' || $_nv === 'false') {
			$_nv = 0;
		}
		if (is_numeric($_nv)) {
			if ($_nv > (count($views)-1)) {
				$_nv = 0;
			}
			foreach($views as $kv => $view_info) {
				if ($_nv-- === 0) {
					return $view_info;
				}
			}
		} else {
			if (isset($views[$_nv])) {
				return $views[$_nv];
			}
		}
		$index = array_key_first($views);
		return $views[$index];
	}

	/**
	 * Selects a view from the provided views array based on request parameters.
	 *
	 * @param array<string, array{0: string, 1?: array, 2?: string}> $views Array mapping view keys to arrays with:
	 *   - [0]: string (required)
	 *   - [1]: optional array
	 *   - [2]: optional string
	 * @param array<string, mixed> $params Request parameters including self::VIEWS_NVIEW_PARAM key which can be int|string|null
	 *
	 * @return array{0: string, 1: string, 2: array, 3: string} Returns a tuple with:
	 *   - [0]: view key (string)
	 *   - [1]: title (string)
	 *   - [2]: view_permissions (array)
	 *   - [3]: form_params (string)
	 */
	static public function viewFromRequest(array $views, array $params): array
	{
 		$_nv = $params[self::VIEWS_NVIEW_PARAM] ?? 0;
		if ($_nv === '' || $_nv === 'false') {
			$_nv = 0;
		}
		if (is_numeric($_nv)) {
			$_nv = (int) $_nv;
		} elseif (is_string($_nv)) {
			foreach ($views as $view => $view_info) {
				if ($view === $_nv || AppHelper::lastWord($view, '/') === $_nv) {
					return $view_info;
				}
			}
			$_nv = 0;
		}
		if ($_nv > (count($views)-1)) {
			$_nv = 0;
		}
		foreach($views as $kv => $view_info) {
			if ($_nv-- === 0) {
				return $view_info;
			}
		}
		throw new InvalidArgumentException("No views defined");
	}

	/// @return [ view_name, title, form_model, $permissions, $view_params ]
	static public function formFromRequest(array $views, array $params): array
	{
		$_nv = $params[self::VIEWS_NVIEW_PARAM] ?? 0;
		if ($_nv === '' || $_nv === 'false') {
			$_nv = 0;
		}
		if (is_numeric($_nv)) {
			$_nv = (int) $_nv;
		} elseif (is_string($_nv)) {
			foreach ($views as $view => $view_info) {
				if (is_numeric($view)) {
					$view = $view_info[0];
				}
				if ($view === $_nv || AppHelper::lastWord($view, '/') === $_nv) {
					return $view_info;
				}
			}
			$_nv = 0;
		}
		if ($_nv > (count($views)-1)) {
			$_nv = 0;
		}
		foreach ($views as $kv => $view) {
			if ($_nv-- === 0) {
				return $view;
			}
		}
		throw new InvalidArgumentException("No views defined");
	}

	/// @return [ view_name, title, $model_name, $permissions ]
	static public function reportFromRequest(array $views, array $params): array
	{
		$_nv = $params[self::VIEWS_NVIEW_PARAM] ?? false;
		if ($_nv !== false) {
			if (is_numeric($_nv)) {
				if ($_nv > (count($views)-1)) {
					$_nv = 0;
				}
				foreach($views as $kv => $view) {
					if ($_nv-- === 0) {
						return [ $kv, $view[0], $view[1], $view[2]??[], $view[3]??'' ];
					}
				}
			} else {
				if (!isset($views[AppHelper::lastWord($_nv,'/')])) {
					throw new InvalidConfigException("$_nv: view not found");
				}
				return [ $_nv, $views[$_nv][0], $views[$_nv][1], $views[$_nv][2]??[], $views[$_nv][3]??''];
			}
		}
		return [ 'reports', null, null, [] ];
	}


	public static function setConfig(string $form_name, string $name, $value)
	{
		if (!isset($_SESSION['formconfig'])) {
			$_SESSION['formconfig'] = [];
		}
		if (!isset($_SESSION['formconfig'][$form_name])) {
			$_SESSION['formconfig'][$form_name] = [];
		}
		$_SESSION['formconfig'][$form_name][$name] = $value;
	}

	public static function getConfig(string $form_name, string $name, $default_value = null)
	{
		$v = null;
		if (isset($_SESSION['formconfig'][$form_name][$name])
			&& $_SESSION['formconfig'][$form_name][$name] !== $default_value) {
			$v = $_SESSION['formconfig'][$form_name][$name];
		} else if (isset(Yii::$app->params['formconfig'][$form_name][$name])) {
			$v = Yii::$app->params['formconfig'][$form_name][$name];
		}
		if (empty($v)) {
			return $default_value;
		} else {
			return $v;
		}
	}

	public static function fillJsOptions(string $form, array $options): array
	{
		if (!isset($options['enterAsTab'])) {
			$options['enterAsTab'] = AppHelper::yiiparam('FormEnterAsTab', false) === true
				|| FormHelper::getConfig($form, 'FormEnterAsTab', false);
		}
		if (!isset($options['preventBackspaceNavigation'])) {
			$options['preventBackspaceNavigation'] = AppHelper::yiiparam('preventBackspaceNavigation', false) === true
				|| FormHelper::getConfig($form, 'preventBackspaceNavigation', false);
		}
		if (!isset($options['setFocus'])) {
			$options['setFocus'] = AppHelper::yiiparam('setFocus', true) === true
				|| FormHelper::getConfig($form, 'setFocus', true);
		}
		return $options;
	}


	static public function displayButtons(array $buttons, string $sep = '&nbsp;'): string
	{
		$ret = [];
		foreach ($buttons as $name => $button) {
			if (empty($button)) {
				continue;
			}
			if (!empty($button['nocreate'])) {
				continue;
			}
			if (!isset($button['htmlOptions'])) {
				$button['htmlOptions'] = [];
			}
			if (!isset($button['htmlOptions']['name']) && !is_int($name)
				&& $name !== 'submit') {
				$button['htmlOptions']['name'] = $name;
			}
			if (isset($button['htmlOptions']['autofocus'])) {
				$button['htmlOptions']['tabindex'] = static::ti();
			}
			if (!empty($button['slow'])) {
				$button['htmlOptions']['data-slow'] = '1';
			}
			if (!empty($button['slow-spinner'])) {
				$button['htmlOptions']['data-slow-spinner'] = $button['slow-spinner'];
			}
			$caption = $title = $button['title']??$name;
			$icon = $button['icon'] ?? null;
			if ($icon) {
				if (substr($icon, 0, 1) === '/') {
					$title = Html::img($icon, array_merge([
						'class'=>'icon d-lg-none d-inline-block',
						'aria' => [ 'hidden'=>'true', 'label' => $title ],
						'alt' => $title ], $button['iconOptions']??[]));
				} else {
					$hidable_title = "<span class=\"d-none d-lg-inline\">$title</span>";
					if (strpos($icon, '<') !== FALSE) {
						$title = $icon . $hidable_title;
					} else {
						$title = Html::tag('i', '', array_merge([
							'class' => "$icon d-inline-block",
							'aria' => [ 'hidden'=>'true', 'label' => $title ],
							'alt' => $title ], $button['iconOptions']??[])) . $hidable_title;
					}
				}
			}
			$url_return_to = ArrayHelper::remove($button, 'returnTo', null);
			if (empty($button['type'])) {
				$button['type'] = 'button';
			}
			switch ($button['type']) {
			case 'a-post':
				$button['htmlOptions']['data']['method'] = 'post';
				// no break
			case 'a':
				unset($button['htmlOptions']['name']);
				if (!isset($button['htmlOptions']['title'])) {
					$button['htmlOptions']['title'] = $caption;
				}
				Html::addCssClass($button['htmlOptions'], [$name, 'flex']);
				if (empty($htmlOptions['role'])) {
					$button['htmlOptions']['role'] = 'button';
				}
				if (!empty($button['url'])) {
					$full_url = self::prepareButtonUrl($button['url'], $url_return_to);
					$ret[] = Html::a(
						$title,
						$full_url??'javascript:void(0);',
						$button['htmlOptions']);
				} else {
					$ret[] = Html::a($title, 'javascript:void(0);', $button['htmlOptions']);
				}
				break;
			case 'ajax':
				$request_url = Url::to($button['url']);
				$ajax_options = $button['ajaxOptions']??[];
// 				if (!YII_ENV_PROD) {
// 					$ajax_success = $ajax_options['success']??'console.log("Success: ", data)';
// 					$ajax_error = $ajax_options['error']??'console.log("Error: ", e.responseText)';
// 					$ajax_before_send = $ajax_options['beforeSend']??'console.log("Before send: ", jqXHR, settings)';
// 					$ajax_complete = $ajax_options['complete']??'console.log("Complete: ", jqXHR, textStatus)';
// 				} else {
					$ajax_success = $ajax_options['success']??'';
					$ajax_error = $ajax_options['error']??'';
					$ajax_before_send = $ajax_options['beforeSend']??'';
					$ajax_complete = $ajax_options['complete']??'';
// 				}
				$button['htmlOptions']['onclick'] = <<<ajax
javascript:
var _button = this;
$.ajax({
	url: '$request_url',
	type: 'get',
	dataType: 'json',
	complete: function (jqXHR, textStatus) {
$ajax_complete;
	},
	beforeSend: function (jqXHR, settings) {
$ajax_before_send;
	},
	success: function (data) {
$ajax_success;
	},
	error: function (e) {
$ajax_error;
	}
});
ajax;
				$ret[] = Html::button($title, $button['htmlOptions']);
				break;
			case 'ajax-post':
				if (!is_array($button['url'])) {
					throw new InvalidConfigException("Ajax-post: button url must be array");
				}
				$request_url = Url::to(array_shift($button['url']));
				$data = json_encode($button['url']);
				$button['htmlOptions']['onclick'] = <<<ajax
javascript:
var btn = $(this);
$.ajax({
	url: '$request_url',
	type: 'post',
	dataType: 'json',
	data: $data,
	complete: function (jqXHR, textStatus) {
		console.log('Complete: ', jqXHR, textStatus);
	},
	beforeSend: function (jqXHR, settings) {
		console.log('Before send: ', jqXHR, settings);
	},
	success: function (data) {
		btn.hide();
		console.log('Success: ', data);
	},
	error: function (e) {
		console.log("Error", e.responseText);
	}
});
ajax;
				$ret[] = Html::button($title, $button['htmlOptions']);
				break;
			case 'submit':
				$ret[] = Html::submitButton($title, $button['htmlOptions']);
				break;
			case 'reset':
				$ret[] = Html::resetButton($title, $button['htmlOptions']);
				break;
			case 'button':
			case 'button-post':
			case 'button-trigger':
				if (isset($button['url'])) {
					$full_url = self::prepareButtonUrl($button['url'], $url_return_to);
				} else {
					$full_url = null;
				}
				if ($button['type'] === 'button-post') {
					$button['htmlOptions']['data']['method'] = 'post';
				}
				if ($button['type'] === 'button-trigger') {
					$button['htmlOptions']['data']['url'] = $full_url;
				} else {
					if ( $full_url && !isset($button['htmlOptions']['onclick'])) {
						if (StringHelper::startsWith($full_url, 'javascript:')) {
							$button['htmlOptions']['onclick'] = substr($full_url, 11);
						} else {
							$button['htmlOptions']['onclick'] = "window.location.href='$full_url'";
						}
					}
				}
				$ret[] = Html::button($title, $button['htmlOptions']);
				break;
			case 'select':
				if (isset($button['url']) && !isset($button['htmlOptions']['onchange'])) {
					$full_url = self::prepareButtonUrl($button['url'], $url_return_to);
					$button['htmlOptions']['onchange'] = "window.location.href='$full_url'";
				}
				$ret[] = Html::dropDownList( $name, $button['selections']??null,
					$button['options'], $button['htmlOptions']);
				break;
			case "submitPostForm":
				$post_form = Html::beginForm(
					self::prepareButtonUrl($button['url'], $url_return_to),
					'post',
					$button['formOptions']??['class' => 'd-flex']);
				foreach ($button['hiddenInputs']??[] as $hidden_name => $hidden_value) {
					$post_form .= Html::hiddenInput($hidden_name, $hidden_value);
				}
				$post_form .= Html::submitButton($title, $button['htmlOptions']);
				$post_form .= Html::endForm();
				$ret[] = $post_form;
				break;
			case 'html':
				$ret[] = $button['html'];
				break;
			case 'dropdown':
				$selections = $button['selections'];
				$dropdownId = 'dd_' . uniqid();

				// Dropdown trigger button (looks like regular btn)
				$triggerBtn = Html::button($title, array_merge($button['htmlOptions'] ?? [], [
					'class' => trim(($button['htmlOptions']['class'] ?? 'btn btn-primary btn-sm') . ' dropdown-toggle no-caret'),
					'type' => 'button',
					'data-bs-toggle' => 'dropdown',
					'aria-expanded' => 'false',
					'id' => $dropdownId,
				]));

				// Dropdown menu items as normal POST links
				$menuItems = [];
				foreach ($selections as $value => $label) {
					$url_params = self::buttonUrlAsRoute($button['url']);
					$url_params['target'] = $value;
					if (isset($button['htmlOptions']['name'])) {
						$url_params[$button['htmlOptions']['name']] = $value;
					}
					$requestUrl = Url::to($url_params);
					$menuItems[] = Html::a($label, $requestUrl, [
						'class' => 'dropdown-item',
						'data-confirm' => $button['confirm'] ?? 'Confirm action?',
					]);
				}

				$dropdownMenu = Html::ul($menuItems, [
					'class' => 'dropdown-menu',
					'aria-labelledby' => $dropdownId,
					'encode' => false  // Important: don't encode onclick handlers
				]);

				$ret[] = Html::tag('div', $triggerBtn . $dropdownMenu, [
					'class' => 'dropdown d-inline-block me-1'
				]);
				break;

			case 'split':
				// A split button: the main half runs 'url' (usually a javascript:
				// quick action), the caret opens 'selections' as links built from
				// 'menu_url'. Bootstrap 5 markup, so it needs no extra asset.
				$splitId = 'split_' . uniqid();
				$mainOptions = $button['htmlOptions'] ?? [];
				$mainClass = $mainOptions['class'] ?? 'btn btn-secondary btn-outline';
				$mainUrl = isset($button['url'])
					? self::prepareButtonUrl($button['url'], $url_return_to) : null;
				if ($mainUrl && !isset($mainOptions['onclick'])) {
					$mainOptions['onclick'] = StringHelper::startsWith($mainUrl, 'javascript:')
						? substr($mainUrl, 11) : "window.location.href='$mainUrl'";
				}
				unset($mainOptions['class']);
				$mainBtn = Html::button($title, array_merge($mainOptions,
					['type' => 'button', 'class' => $mainClass]));

				$caretBtn = Html::button(
					Html::tag('span', $button['caret_label'] ?? 'Más opciones',
							  ['class' => 'visually-hidden']),
					['type' => 'button',
					 'class' => trim($mainClass . ' dropdown-toggle dropdown-toggle-split'),
					 'data-bs-toggle' => 'dropdown',
					 'aria-expanded' => 'false',
					 'id' => $splitId,
					 'encode' => false]);

				$menuItems = [];
				foreach ($button['selections'] ?? [] as $value => $label) {
					$url_params = self::buttonUrlAsRoute($button['menu_url'] ?? $button['url']);
					$url_params[$button['menu_param'] ?? 'format'] = $value;
					$item_options = ['class' => 'dropdown-item'];
					if (isset($button['confirm'])) {
						$item_options['data-confirm'] = $button['confirm'];
					}
					// the export runs outside pjax: it returns a file, not html
					$item_options['data-pjax'] = '0';
					$menuItems[] = Html::a($label, Url::to($url_params), $item_options);
				}
				$menu = Html::ul($menuItems, [
					'class' => 'dropdown-menu dropdown-menu-end',
					'aria-labelledby' => $splitId,
					'encode' => false]);

				$ret[] = Html::tag('div', $mainBtn . $caretBtn . $menu,
								   ['class' => 'btn-group d-inline-block me-1']);
				break;

			default:
				throw new \Exception($button['type'] . ': button type not supported');
			}
		}
		return implode($sep, $ret);
	}

	/**
	 * Turns a button url into a route array that Url::to() can still extend with
	 * extra parameters.
	 *
	 * The dropdown-style buttons add their own parameter to the url. Casting a
	 * string url with (array) works only while the url carries no query of its
	 * own: '.../move?id=7' plus 'target' came out as '.../move?id=7?target=x',
	 * with the second '?' making 'id' swallow the target. Splitting the query
	 * back into route parameters lets Url::to() join them with '&'.
	 *
	 * Urls with a scheme or a host are left alone: they are not routes and
	 * rebuilding them from their path would drop the host.
	 */
	static private function buttonUrlAsRoute(string|array $url): array
	{
		if (is_array($url)) {
			return $url;
		}
		$parts = parse_url($url);
		if ($parts === false || isset($parts['scheme']) || isset($parts['host'])
			|| empty($parts['query'])) {
			return [$url];
		}
		parse_str($parts['query'], $query_params);
		$route = [$parts['path'] ?? ''];
		if (isset($parts['fragment'])) {
			$query_params['#'] = $parts['fragment'];
		}
		return array_merge($route, $query_params);
	}

	static private function prepareButtonUrl(string|array $url, ?string $url_return_to, array $params = []): string
	{
		switch ($url_return_to) {
			case 'current':
				$url_return_to = Url::current();
				break;
			case 'home':
				$url_return_to = Url::home();
				break;
			case 'previous':
				$url_return_to = Url::previous();
				break;
			case 'referrer':
				$url_return_to = Yii::$app->request->referrer;
				break;
		}
		$full_url = Url::to($url);
		if (!StringHelper::startsWith($full_url, 'javascript:')) {
			if ($url_return_to) {
				if (strpos($full_url, '?') !== FALSE) {
					$full_url .= '&';
				} else {
					$full_url .= '?';
				}
				$full_url .= "returnTo=$url_return_to";
			}
		}
		return $full_url;
	}

	static public function hasPermission(bool|array|null $perms, string $perm): bool
	{
		if (is_bool($perms)) {
			return $perms;
		}
		if ($perm === '' || $perms === null) {
			return true;
		}
		if ($perms === []) {
			return false;
		}
		return in_array($perm, $perms, true);
	}

	static public function removePermission(array|bool|null $perms, string $perm): array
	{
		if (empty($perms) || $perms === true) {
			return [];
		}
		$k = array_search($perm, $perms, true);
		if ($k !== false) {
			unset ($perms[$k]);
		}
		return $perms;
	}

	static public function hasAllPermissions(array|bool $perms, array $req_perms = []): bool
	{
		if (is_bool($perms)) {
			return $perms;
		}
		if ($req_perms === []) {
			return true;
		}
		if ($perms === []) {
			return false;
		}
		foreach ($req_perms as $req_perm) {
			if (!in_array($req_perm, $perms, true)) {
				\Yii::warning("$req_perm: permission not granted");
				return false;
			}
		}
		return true;
	}


	static public function hasAnyPermissions($perms, array $req_perms = []): bool
	{
		if ($perms === false) {
			return false;
		}
		if ($req_perms === []) {
			return true;
		}
		if ($perms === []) {
			return true;
		}
		foreach( $req_perms as $req_perm) {
			if (in_array($req_perm, $perms, true)) {
				return true;
			}
		}
		return false;
	}


	static public function mergePermissions(array $final_perms, ?array $extra_perms): array
	{
		if (empty($extra_perms)) {
			return $final_perms;
		}
		foreach ($extra_perms as $extra_perm) {
			if ($extra_perm[0] === '-') {
				$extra_perm = substr($extra_perm,1);
				if (in_array($extra_perm, $final_perms, true)) {
					ArrayHelper::removeValue($final_perms, $extra_perm);
				}
			} else {
				if (!in_array($extra_perm, $final_perms, true)) {
					$final_perms[] = $extra_perm;
				}
			}
		}
		return $final_perms;
	}

	static public function detailsTag(string $summary, string $body, bool $open = false,
						array $detail_options = [], array $summary_options = [])
	{
		$dt = '<details';
		if ($open) {
			$dt .= ' open';
		}
		if (!isset($detail_options['data']['id'])) {
			$detail_options['data']['id'] = self::detailsIdFromSummary($summary);
		}
		$dt .= Html::renderTagAttributes($detail_options) . '>';
		$encode_summary = boolval(ArrayHelper::remove($summary_options, 'encodeSummary', true));
		$summary_tag = trim(strval(ArrayHelper::remove($summary_options, 'summaryTag', null)));
		$summary_tag_options = ArrayHelper::remove($summary_options, 'summarytagOptions', []);
		$dt .= '<summary' . Html::renderTagAttributes($summary_options) . '>';
		$summary_content = $encode_summary ? Html::encode($summary) : $summary;
		if ($summary_tag !== '') {
			$dt .= Html::tag($summary_tag, $summary_content, $summary_tag_options);
		} else {
			$dt .= $summary_content;
		}
		$dt .= "</summary>\n";
		$dt .= $body;
		$dt .= "</details>\n";
		return $dt;
	}

	static public function columnUrlCreatorWithReturnTo($action, $model, $key, $index, $column)
	{
		$params = is_array($key) ? $key : ['id' => (string) $key];
		$params[0] = $column->controller ? $column->controller . '/' . $action : $action;
		$params['returnTo'] = Url::current();
		return Url::toRoute($params);
	}

	static public function jsonColumnUrlCreatorWithReturnTo($action, $model, $key, $index, $column)
	{
		if ($column->controller) {
			if (str_contains($key, '/')) {
				$params = [ $column->controller . "['$key']/$action"];
			} else {
				$params = [ $column->controller . "/$key/$action"];
			}
		} else {
			$params = is_array($key) ? $key : ['id' => (string) $key];
		}
		$params['returnTo'] = Url::current();
		return Url::toRoute($params);
	}


	static public function toOpExpression($value, bool $strict, ?string $def_operator = null): array
	{
		if (!is_array($value)) {
			if ($def_operator === 'BOOL') {
				return [ 'op' => '=', 'v' => static::stringToBool($value) ];
			} else if (is_string($value) && $value !== '') {
				if (substr($value,0,2) === '{"' && substr($value,-2) === '"}') {
					return [ 'op' => $def_operator, 'v' => json_decode($value, true)];
				} else if (preg_match('/^(=|<>|<=|>=|>|<)(.*)$/', $value, $matches)) {
					return [ 'v' => $matches[2], 'op' => $matches[1] ];
				} else if (preg_match("/^IN\((.*)\)$/", $value, $matches)) {
					return [ 'v' => explode(',',$matches[1]), 'op' => '=' ];
				}
			}
		} else {
			if (isset($value['op'])) {
				if (isset($value['lft'])) {
					$value = [ 'op' => $value['op'], 'v' => $value['lft'] ];
				}
				if ($value['op'] === 'BOOL') {
					$value = [ 'op' => '=', 'v' => static::stringToBool($value['v']) ];
				}
				return $value;
			}
		}
		if ($def_operator) {
			return [ 'op' => $def_operator, 'v' => $value ];
		} else {
			return [ 'op' => $strict ? '=' : 'LIKE', 'v' => $value ];
		}
	}
	static public function modalSize(?string $size = null): string
	{
		if ($size === "small") {
			return Modal::SIZE_SMALL;
		} else if ($size === "large") {
			return Modal::SIZE_LARGE;
		} else if ($size === "extra_large") {
			return Modal::SIZE_EXTRA_LARGE;
		} else {
			return Modal::SIZE_DEFAULT;
		}
	}

	static public function controlSize(?string $layout = null, string $prepend = ''): string
	{
		if ($layout === "short") {
			return $prepend . 'large';
		} else if ($layout === 'medium') {
			return $prepend . 'md';
		} else if ($layout === null || $layout === 'large') {
			return $prepend . 'sm';
		} else {
			throw new \Exception("$layout: unsupported layout");
		}
	}

	public static function renderTitle(?string $supertitle, ?string $title, ?string $subtitle,
									   array $title_options = []): string
	{
        $parts = [];
        if ($supertitle) {
            if (!$title && !$subtitle) {
                $parts['title'] = "<div class=supertitle>$supertitle</div>";
            } else {
                $parts['supertitle'] = "<div class=supertitle>$supertitle</div>";
            }
        }
        if ($title) {
			$title_tag = ArrayHelper::remove($title_options, 'tag', 'div');
			Html::addCssClass($title_options, 'title');
            $parts['title'] = Html::tag($title_tag, $title, $title_options);
        }
        if ($subtitle) {
            if (!$title && !$supertitle) {
                $parts['title'] = "<div class=subtitle>$subtitle</div>";
            } else  {
                $parts['subtitle'] = "<div class=subtitle>$subtitle</div>";
            }
        }
        if (count($parts)) {
			return implode('', $parts);
        } else {
			return '';
		}
	}

	static public function joinMany2ManyModels(null|array $models, string $record_format = 'long',
		bool $make_links = false, string $tag = 'ul', array $tag_options = [], $context = null): string
	{
		if (empty($models)) {
			return "";
		}
		$attrs = [];
		foreach ($models as $model) {
			if ($model !== null) {
				$desc = $model->recordDesc($record_format, 0, $context);
				if (trim($desc) === '') {
					continue;
				}
				if ($make_links) {
					$route = ($context ?: Yii::$app->controller)?->getRoutePrefix()
						. $model->controllerName() . '/';
					$url = $route . strval($model->getPrimaryKey());
					$attrs[] = "<a href='$url'>" .  $desc . "</a>";
				} else {
					$attrs[] = $desc;
				}
			}
		}
		switch ($tag) {
			case 'ul':
				return Html::tag($tag, '<li>' . join('</li><li>', $attrs) . '</li>', $tag_options);
			case 'br':
				return implode('<br/>', $attrs);
			case ', ':
			case ',':
				return implode($tag, $attrs);
			case 'span':
			case 'badge':
			default:
				$ret = '';
				foreach ($attrs as $attr) {
					$ret .= Html::tag($tag, $attr, $tag_options);
				}
				return $ret;
		}
	}

	static public function joinHasManyModels($parent, array|null|string $models,
		string $record_format = 'long', string $tag = 'ul', array $tag_options = [],
		$context = null): string
	{
		if (is_string($models)) {
			return $models;
		}
		if (empty($models)) {
			return "";
		}
		$keys = $parent->getPrimaryKey(true);
		$keys[0] = 'view';
		$parent_route = Url::toRoute($keys);
		$attrs = [];
		if (str_ends_with($record_format, '_with_link')) {
			$record_format = substr($record_format, 0, -10);
			$is_link = true;
		} else {
			$is_link = false;
		}
		foreach ($models as $model) {
			if ($model !== null) {
				if ($is_link) {
					$url = Url::to(array_merge([$parent_route . '/'.  $model->controllerName(). '/view'], $model->getPrimaryKey(true)));
					$attrs[] = "<a href='$url'>" .  $model->recordDesc($record_format, 0, $context) . "</a>";
				} else {
					$attrs[] = $model->recordDesc($record_format, 0, $context);
				}
			}
		}
		switch ($tag) {
			case 'ul':
				return Html::tag($tag, '<li>' . join('</li><li>', $attrs) . '</li>', $tag_options);
			case 'span':
				return Html::tag($tag, implode('', $attrs), $tag_options);
			case 'br':
				return implode('<br/>', $attrs);
			case ', ':
			case ',':
				return implode($tag, $attrs);
			case 'raw':
				return $attrs;
			default:
				return Html::tag($tag, join("</$tag><$tag>", $attrs), $tag_options);
		}
	}

	static function modelsToHandyFieldValues(array $models, string $model_format, string $result_format)
	{
		if (empty($models)) {
			return [];
		}
		$ret = [];
		foreach($models as $model) {
			$ret[$model->getPrimaryKey()] = $model->recordDesc($model_format);
		}
		return $models[0]->formatHandyFieldValues('', $ret, $result_format);
	}

	static private function detailsIdFromSummary($summary)
	{
		$id = strtolower($summary);                  // Lowercase
		$id = preg_replace('/[^a-z0-9]+/', '-', $id); // Replace non-alphanum with dashes
		$id = trim($id, '-');                      // Remove trailing -
		return $id;
	}

	static public function stringToBool(string $str): bool
	{
		$str = strtolower(trim($str));
		$trueValues = ['true', '1', 'yes', 'on'];
		$falseValues = ['false', '0', 'no', 'off'];

		if (in_array($str, $trueValues, true)) {
			return true;
		} elseif (in_array($str, $falseValues, true)) {
			return false;
		}
		return false;
	}

	/**
	 * Core that renders an array of records as a Bootstrap table with
	 * Yii2 formats and, optionally, an actions column with buttons.
	 *
	 * @param array $data Table rows: array of associative arrays.
	 * @param array $columnFormats Key = column name, value = formatter type (e.g. 'text', 'date', 'raw').
	 * @param array $buttons Per-row buttons (see arrayAsTableWithButtons()).
	 * @param array $options Table options (see arrayAsTableWithButtons()).
	 * @return string Table HTML.
	 */
	private static function arrayAsTableRender(array $data, array $columnFormats = [], array $buttons = [], array $options = []): string
	{
		if (empty($data)) {
			return '<p>No hay datos para mostrar.</p>';
		}
		$formatter = Yii::$app->formatter;
		$with_actions = !empty($buttons);
		$columns_keys = array_keys(reset($data));
		if($with_actions){
			$columns = array_filter($columns_keys, fn($col) => !str_starts_with($col, '_'));
		}
		$columns = array_values($columns_keys);
		$table_class = $options['tableClass'] ?? 'table table-bordered table-striped';

		$html = '<table class="' . Html::encode($table_class) . '">';
		$html .= '<thead><tr>';

		// Header with column names
		foreach ($columns as $col) {
			$html .= Html::tag('th', Html::encode($col));
		}
		if ($with_actions) {
			$html .= Html::tag('th', Html::encode($options['actionsColumns'] ?? 'Acciones'));
		}
		$html .= '</tr></thead><tbody>';

		// Data rows
		foreach ($data as $row) {
			$html .= '<tr>';
			foreach ($columns as $col) {
				$value = $row[$col] ?? null;
				// If a format is defined for the column, apply it using the formatter
				if (isset($columnFormats[$col])) {
					$formattedValue = call_user_func($formatter, 'as' . ucfirst($columnFormats[$col])($value));
				} else {
					// By default, encode HTML to prevent injection
					$formattedValue = Html::encode((string)$value);
				}
				$html .= Html::tag('td', $formattedValue);
			}
			if ($with_actions) {
				$html .= Html::tag('td', static::arrayAsTableButtonsCell($buttons, $row));
			}
			$html .= '</tr>';
		}

		$html .= '</tbody></table>';

		return $html;
	}
	private static function arrayAsTableButtonsCell(array $buttons, array $row): string
	{
		$cell = '';
		foreach ($buttons as $name => $button) {
			$url = $button['url'] ?? null;
			if ($url instanceof \Closure) {
				$url = $url($row);
			}
			if (empty($url)) {
				continue;
			}
			$title = $button['title'] ?? (is_string($name) ? $name : '');
			if (!empty($button['icon'])) {
				$title = Html::tag('i', '', ['class' => $button['icon'], 'aria' => ['hidden' => 'true']]) . ' ' . $title;
			}
			$options = $button['htmlOptions'] ?? [];
			if (($button['type'] ?? 'a') === 'a-post') {
				$options['data']['method'] = 'post';
			}
			$options['class'] ??= 'btn btn-sm btn-link';
			$cell .= Html::a($title, $url, $options) . ' ';
		}
		return $cell;
	}
	public static function arrayAsTable(array $data, array $columnFormats = []): string
	{
		return static::arrayAsTableRender($data, $columnFormats);
	}
	/**
	 * Renders like arrayAsTable() but adds an actions column with per-row buttons.
	 *
	 * @param array $data Table rows: array of associative arrays.
	 * @param array $columnFormats Key = column name, value = formatter type (e.g. 'text', 'date', 'raw').
	 * @param array $buttons Per-row buttons. Each item:
	 * 	- 'title': button label (defaults to the button name).
	 * 	- 'icon': icon class (e.g. 'fa-solid fa-eye').
	 * 	- 'url': array/string with the URL (same for all rows) or a Closure
	 * 	  fn(array $row): mixed that returns the URL for that row. If empty, the button is omitted.
	 * 	- 'type': 'a' (link; default) or 'a-post' (POST link, e.g. delete).
	 * 	- 'htmlOptions': link attributes (e.g. class, target, data-confirm).
	 * @param array $options Table options:
	 * 	- 'tableClass': table CSS classes (default 'table table-bordered table-striped').
	 * 	Row keys starting with '_' are internal data: they are not
	 * 	rendered as a column, but are available in the 'url' closures.
	 * @return string Table HTML.
	 */
	public static function arrayAsTableWithButtons(array $data, array $columnFormats = [], array $buttons = [], array $options = []): string
	{
		return static::arrayAsTableRender($data, $columnFormats, $buttons, $options);
	}

	/**
	 * Renders a record (associative array) as a Bootstrap table with Yii2 format.
	 *
	 * @param array $record Associative array with the data.
	 * @param array $columnFormats Key = field name, value = format type (e.g. 'text', 'date', 'decimal').
	 * @return string Formatted table HTML.
	 */
	public static function recordAsTable(array $record, array $columnFormats = []): string
	{
		if (empty($record)) {
			return '<p>No hay datos para mostrar.</p>';
		}

		$formatter = Yii::$app->formatter;

		$html = '<table class="table table-bordered table-striped">';
		$html .= '<tbody>';

		foreach ($record as $key => $value) {
			// Format value according to the given type
			if (isset($columnFormats[$key])) {
				$formattedValue = call_user_func($formatter, 'as' . ucfirst($columnFormats[$key])($value));
			} else {
				$formattedValue = Html::encode((string)$value);
			}
			$html .= '<tr>';
			$html .= Html::tag('th', Html::encode($key));
			$html .= Html::tag('td', $formattedValue);
			$html .= '</tr>';
		}

		$html .= '</tbody></table>';

		return $html;
	}


} // class
