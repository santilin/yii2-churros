<?php

namespace santilin\churros\widgets;

use yii\helpers\{Html,Url,StringHelper,HtmlPurifier,Markdown};
use yii\base\Component;
use yii\base\InvalidArgumentException;
use santilin\churros\helpers\AppHelper;

class ExpandableTextView extends Component
{
    /**
     * Maximun text length
     * @var
     */
	public $model = null;
	public $attribute = null;
    public $rows = 10;
    public $format = 'text';
	public $button_title = 'Leer más...';
	public $markdown_flavor = null;
	public $captionOptions = ['class' => 'see-more-content'];
	public $contentOptions = ['class' => 'see-more-container'];
	public $modalBodyOptions = [];
	public $modalTitle = null;

	public function init()
	{
		if (!$this->model || !$this->attribute) {
			throw new InvalidArgumentException("'model' and 'attribute' must be defined");
		}
		parent::init();
	}

    /**
     * {@inheritdoc}
     * @todo Place the hellip instead of an space
     */
    public function render()
    {
		$title = $this->modalTitle ?? $this->model->getAttributeLabel($this->attribute);
		$title = Html::encode((string)$title);
		$raw = $this->model->getAttribute($this->attribute);
		if ($raw === null || (is_string($raw) && !trim($raw)) || (is_array($raw) && count($raw) === 0)) {
			return '';
		}
		if (is_array($raw)) {
			$raw = print_r($raw, true);
		}
		$raw = (string)$raw;
		if ($this->format === 'html') {
			$text = HtmlPurifier::process($raw);
		} else if ($this->format === 'markdown') {
			$text = Markdown::process($raw, $this->markdown_flavor);
			$text = HtmlPurifier::process($text);
		} else {
			$text = nl2br(Html::encode($raw));
		}
		$text = trim($text);
		if ($this->rows === 0) {
			return $text;
		}
		$pk = $this->model->getPrimaryKey();
		$cell_key = preg_replace('/[^a-zA-Z0-9_]/', '_',
			get_class($this->model) . '_' . json_encode($pk) . '_' . $this->attribute);
		$truncated_text = AppHelper::getFirstLines($text, $this->rows);
		if ($this->format === 'html' || $this->format === 'markdown') {
			$truncated_text = HtmlPurifier::process($truncated_text, function($config) {
				$config->set('AutoFormat.AutoParagraph', true);
				$config->set('HTML.TidyLevel', 'heavy');
			});
		}
		if ($truncated_text === $text) {
			return $text;
		}
		$raw_js = json_encode($raw, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
		$button_title = Html::encode((string)$this->button_title);
		$modal = <<<modal
<div class="modal fade" id="modalSeeMore_$cell_key" tabindex="-1" aria-labelledby="modalSeeMore_$cell_key" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-md">
		<div class="modal-content">
			<div class="modal-header bg-secondary text-white">
				<button type="button" class="btn btn-primary p-1" data-bs-dismiss="modal" id="CopyClipboardBtn_$cell_key"><i class="far fa-clipboard"></i></button>
				<button type="button" class="btn btn-primary p-1" id="ShowSourceBtn_$cell_key"><i class="fas fa-code"></i></button>
				&nbsp;
				<h1 class="modal-title fs-5" id="modalSeeMoreTitle_$cell_key">$title</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
			</div>
			<div class="modal-body" id="see_more_content_$cell_key">
$text
			</div>
		</div>
	</div>
</div>
<script>
(function(){
	const raw = $raw_js;
	const showBtn = document.getElementById('ShowSourceBtn_$cell_key');
	if (showBtn) {
		showBtn.addEventListener('click', () => {
			const contenedor = document.getElementById('see_more_content_$cell_key');
			if (contenedor) {
				contenedor.textContent = raw;
			}
		});
	}
	const copyBtn = document.getElementById('CopyClipboardBtn_$cell_key');
	if (copyBtn) {
		copyBtn.addEventListener('click', async () => {
			const contenedor = document.getElementById('see_more_content_$cell_key');
			if (!contenedor) { return; }
			const text = contenedor.textContent.trim();
			if (navigator.clipboard && navigator.clipboard.writeText) {
				try { await navigator.clipboard.writeText(text); return; } catch (e) {}
			}
			const textArea = document.createElement("textarea");
			textArea.value = text;
			document.body.appendChild(textArea);
			textArea.select();
			document.execCommand('copy');
			document.body.removeChild(textArea);
		});
	}
})();
</script>
modal;

		$content = Html::tag('span', $truncated_text, $this->captionOptions)
			. '<br/>' . Html::a('<i class="fas fa-book-open"></i>', '#', [
			'title' => $this->button_title,
			'class' => "btn btn-outline-primary btn-sm py-0 px-1 me-1",
			'data' => [
				'bs-toggle' => 'modal',
				'bs-target' => "#modalSeeMore_$cell_key",
			],
		]);
		return $modal . $content;
	}

}
