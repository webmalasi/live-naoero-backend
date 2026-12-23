<?php

namespace App\Services\Content;

use Illuminate\Database\Eloquent\Model;

/**
 * For a model whose text the website and the app show as plain words or
 * marked text: HTML saved by the admin panel's editor is turned into that
 * form whenever the record is saved, however it was saved (admin form, API,
 * import). The model lists its fields in adminTextFields(); a field of a JSON
 * list is written "list.*.field".
 *
 * @see AdminText
 */
trait CleansAdminText
{
    /**
     * @return array{plain?: list<string>, marks?: list<string>}
     */
    abstract protected function adminTextFields(): array;

    public static function bootCleansAdminText(): void
    {
        static::saving(function (Model $model): void {
            /** @var Model&CleansAdminText $model */
            $model->cleanAdminText();
        });
    }

    /** Turns HTML in the listed fields into plain words or marks. */
    public function cleanAdminText(): void
    {
        foreach ($this->adminTextFields() as $form => $fields) {
            $convert = $form === 'marks' ? AdminText::marks(...) : AdminText::plain(...);
            foreach ($fields as $field) {
                if (! str_contains($field, '.*.')) {
                    $value = $this->getAttribute($field);
                    if (is_string($value) && AdminText::hasHtml($value)) {
                        $this->setAttribute($field, $convert($value));
                    }

                    continue;
                }

                [$list, $key] = explode('.*.', $field, 2);
                $rows = $this->getAttribute($list);
                if (! is_array($rows)) {
                    continue;
                }
                $changed = false;
                foreach ($rows as $i => $row) {
                    if (is_array($row) && is_string($row[$key] ?? null) && AdminText::hasHtml($row[$key])) {
                        $rows[$i][$key] = $convert($row[$key]);
                        $changed = true;
                    }
                }
                if ($changed) {
                    $this->setAttribute($list, $rows);
                }
            }
        }
    }
}
