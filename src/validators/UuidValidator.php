<?php
namespace santilin\churros\validators;

use yii\validators\Validator;
use Ramsey\Uuid\Uuid;
use santilin\churros\models\ModelInfoTrait;

class UuidValidator extends Validator
{
	#[\Override]
	public function validateAttribute($model, $attribute)
    {
		$uuid = $model->getAttribute($attribute);
		$exact = $this->options['exact']??true;
		if (!static::validate($uuid, $exact)) {
			if (method_exists($model, 't')) {
				$this->addError($model, $attribute,
					$model->t('churros', "The UUID '{value}' is not valid for {attribute}", [
						'attribute' => $model->getAttributeLabel($attribute),
						'value' => $model->getAttribute($attribute),
					]));
			} else {
				$this->addError($model, $attribute,
					\Yii::t('churros', "The UUID '{value}' is not valid for {attribute}", [
						'attribute' => $attribute ,
						'value' => $model->getAttribute($attribute),
					]));
			}
			return false;
        } else {
			return null;
		}
    }

    #[\Override]
    public function validate($uuid, &$exact = true): bool
    {
		if ($exact) {
			$uuid = Uuid::fromString($uuid);
		} else {
			$matches = [];
			$pat = substr(Uuid::VALID_PATTERN,1,-1);
			if (preg_match("/$pat/", $uuid, $matches)) {
				$uuid = Uuid::fromString($matches[0]);
			}
		}
		if ($uuid instanceof Uuid) {
			return true;
		}
		return false;
    }

}
