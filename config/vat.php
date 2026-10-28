<?php

return [
    // VAT rate in percent (Philippines = 12)
    'rate' => (float) env('VAT_RATE', 12),

    // true  = item prices already include VAT (VAT is "carved out" of the total)
    // false = VAT is added on top of the total
    'inclusive' => (bool) env('VAT_INCLUSIVE', true),
];