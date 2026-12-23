<?php
namespace App\Http\Requests\Admin\Marketing;
use Illuminate\Foundation\Http\FormRequest;
class UpdateLoyaltySettingsRequest extends FormRequest
{
    public function authorize(): bool { return $this->user('admin')?->can('manage loyalty') ?? false; }
    public function rules(): array
    {
        return [
            'loyalty_conversion_rate' => 'required|integer|min:1',
            'loyalty_discount_percentage' => 'required|integer|min:0|max:100',
            'loyalty_enabled' => 'required|boolean',
            // R1: master coin-earning percentage (value % of the cart product total).
            'loyalty_earn_percent' => 'nullable|numeric|min:0|max:100',
            'loyalty_max_redeemable_coins' => 'nullable|integer|min:0',
            'return_window_days' => 'nullable|integer|min:0|max:90',
            'coin_expiry_months' => 'nullable|integer|min:1|max:60',
        ];
    }
}
