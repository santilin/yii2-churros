<?php

namespace santilin\churros\widgets;

use Yii;
use yii\helpers\{ArrayHelper,Html};

class StaticControl extends \yii\widgets\InputWidget
{
	public $value = null;
	public bool $is_form_control = true;
	public string $nullText = '';

	public function run()
	{
		if ($this->value !== null) {
			$value = $this->value;
			if (is_callable($value)) {
				$value = call_user_func($value, $this->model, $this);
			}
		} else if (array_key_exists('value', $this->options)) {
			$value = $this->options['value'];
			unset($this->options['value']);
			if (is_callable($value)) {
				$value = call_user_func($value, $this->model, $this);
			}
		} else {
			$value = Html::getAttributeValue($this->model, $this->field->attribute);
		}
		if ($this->is_form_control) {
			Html::addCssClass($this->options, 'form-control readonly');
		} else {
			Html::addCssClass($this->options, 'no-form-control');
		}
		if (trim(strval($value)) === '') {
			$value = $this->nullText ?: '&nbsp;';
		}
		return Html::tag('div', $value, $this->options);
	}
}
