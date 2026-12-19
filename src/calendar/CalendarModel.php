<?php

namespace santilin\churros\calendar;

/**
 * Class CalendarModel
 * @package edofre\fullcalendarscheduler\models
 */
class CalendarModel extends \yii\base\Model
{
    /**
     * @return array
     */
    public function fields()
    {
        $fields = parent::fields();
        $values = $this->getAttributes();
        foreach ($fields as $field) {
            // If the attribute is not set don't return it in the response
            if (is_null($values[$field] ?? null)) {
                unset($fields[$field]);
            }
        }
        return $fields;
    }
}
