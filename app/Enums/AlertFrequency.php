<?php

namespace App\Enums;

use Illuminate\Validation\Rules\Enum;

enum AlertFrequency: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $frequency) => ['value' => $frequency->value, 'label' => $frequency->label()],
            self::cases(),
        );
    }

    public function label(): string
    {
        return match ($this) {
            self::Daily => 'Daily',
            self::Weekly => 'Weekly',
            self::Monthly => 'Monthly',
        };
    }

    public function dateModifier(): string
    {
        return match ($this) {
            self::Daily => '+1 day',
            self::Weekly => '+1 week',
            self::Monthly => '+1 month',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function validationMessages(): array
    {
        $values = implode(', ', array_column(self::cases(), 'value'));
        $message = 'Choose an alert frequency from '.$values.'. Example: weekly.';

        return [
            'alert_frequency.required' => $message,
            'alert_frequency.'.Enum::class => $message,
        ];
    }
}
