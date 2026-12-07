<?php

namespace App\Http\Requests\Panel\Finance;

use App\Helpers\PermissionHelper;
use App\Http\Requests\BasePermissionRequest;
use App\Models\Finance\AcquiringResolution;
use Illuminate\Validation\Rule;

/**
 * Разбор расхождений: причина и комментарий для набора строк сверки.
 *
 * @phpstan-type ResolutionRow array{date: string, store_id: int|null, organization_id: int|null, merchant: string|null}
 */
class AcquiringResolutionRequest extends BasePermissionRequest
{
    protected string $section = 'finance';

    protected string $action = PermissionHelper::EDIT;

    /**
     * @return array<string, list<string>|array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*.date' => ['required', 'date_format:Y-m-d'],
            'rows.*.store_id' => ['nullable', 'integer', 'exists:stores,id'],
            'rows.*.organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'rows.*.merchant' => ['nullable', 'string', 'max:20'],
            'reason' => [Rule::requiredIf($this->isMethod('POST')), Rule::in(AcquiringResolution::REASONS)],
            'comment' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rows.required' => 'Не выбрано ни одной строки сверки.',
            'reason.required' => 'Выберите причину расхождения.',
            'reason.in' => 'Неизвестная причина расхождения.',
            'comment.max' => 'Комментарий — не длиннее 2000 символов.',
        ];
    }

    /**
     * @return list<ResolutionRow>
     */
    public function rows(): array
    {
        /** @var list<array{date: string, store_id?: int|string, organization_id?: int|string, merchant?: string}> $rows */
        $rows = $this->validated('rows', []);

        return array_map(fn (array $row): array => [
            'date' => $row['date'],
            'store_id' => isset($row['store_id']) ? (int) $row['store_id'] : null,
            'organization_id' => isset($row['organization_id']) ? (int) $row['organization_id'] : null,
            'merchant' => isset($row['merchant']) && $row['merchant'] !== '' ? (string) $row['merchant'] : null,
        ], $rows);
    }
}
