<?php
namespace santilin\churros\widgets;

use Yii;
use yii\helpers\Html;
use yii\helpers\Url;
use santilin\churros\helpers\AppHelper;
use santilin\churros\widgets\GalleryShow;

/**
 * A blend of FileInput and GalleryShow
 *
 * @author Santilin <software@noviolento.es>
 */
class GalleryInput extends \kartik\file\FileInput
{

	public ?string $controller_url = null;
	public ?string $caption = null;
	public bool $show_caption = false;

    /**
     * {@inheritdoc}
     */
    public function run()
    {
		if ($this->controller_url === '' || substr($this->controller_url,-1,1) === '/') {
			$this->controller_url .= $this->model->controllerName();
		}
		$this->pluginOptions = [
				'showUpload' => false,
				'showDrag' => true,
				'showRemove' => true,
				'initialPreviewAsData' => true,
				'overwriteInitial' => true
		];
		$images = Html::getAttributeValue($this->model, $this->attribute);
		if ((is_string($images) && $images !== '') || is_array($images) && count($images) !== 0) {
			$show_options = $this->options;
			$show_options['id'] = 'fake-' . $show_options['id'];
			if (isset($this->options['caption'])) {
				$show_options['caption'] = $this->options['show_caption'];
			}
			echo GalleryShow::widget([
				'controller_url' => $this->controller_url,
				'model' => $this->model,
				'attribute' => $this->attribute,
				'options' => $show_options,
			]);
		}
		echo Html::tag('div', parent::run(), [ 'id' =>  "input_" . $this->options['id'] ]);
		$this->registerClientScript();
	}

    public function registerClientScript()
    {
		if (isset($this->options['caption'])) {
			$caption = $this->options['caption'];
			$view = $this->getView();

			$id = "input_" . $this->options['id'];
			$js = "$('#$id .file-preview').prepend('<p>$caption</p>');";
			$view->registerJs($js);
		}
    }

}
