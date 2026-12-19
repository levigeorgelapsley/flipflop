<?php
declare(strict_types=1);

/**
 * Form fields. Each has a visible label above it, an optional hint, and an error slot
 * directly under it. The browser script (assets/js/app.js) fills the same slot as the user types.
 *
 * $o keys: type, value, required, hint, attrs (extra HTML attributes), options (for select),
 *          placeholder_option (first empty choice of a select), rows (textarea), errors.
 */
function field(string $name, string $label, array $o = []): string
{
    $type = $o['type'] ?? 'text';
    $errors = $o['errors'] ?? [];
    $id = $o['id'] ?? 'f-' . str_replace(['[', ']'], ['-', ''], $name);
    $value = array_key_exists('__old', $GLOBALS) && array_key_exists($name, $GLOBALS['__old'])
        ? $GLOBALS['__old'][$name]
        : ($o['value'] ?? '');
    $required = !empty($o['required']);
    $hasError = isset($errors[$name]);
    $describedBy = trim(($o['hint'] ?? '') !== '' ? "$id-hint" : '');
    $describedBy = trim("$describedBy $id-error");

    $control = match ($type) {
        'select' => 'form-select',
        'file' => 'form-control',
        default => 'form-control',
    };
    $attrs = ['id' => $id, 'name' => $name, 'class' => trim($control . ($hasError ? ' is-invalid' : '') . ' ' . ($o['class'] ?? '')), 'aria-describedby' => $describedBy];
    if ($required) {
        $attrs['required'] = true;
        $attrs['aria-required'] = 'true';
    }
    if ($hasError) {
        $attrs['aria-invalid'] = 'true';
    }
    $attrs += $o['attrs'] ?? [];
    $attrs['data-label'] = mb_strtolower($label);

    $control = match ($type) {
        'select' => '<select' . html_attrs($attrs) . '>' . select_options($o['options'] ?? [], (string) $value, $o['placeholder_option'] ?? null) . '</select>',
        'textarea' => '<textarea' . html_attrs($attrs + ['rows' => (string) ($o['rows'] ?? 3)]) . '>' . e($value) . '</textarea>',
        'file' => '<input' . html_attrs($attrs + ['type' => 'file']) . '>',
        default => '<input' . html_attrs($attrs + ['type' => $type, 'value' => (string) $value]) . '>',
    };

    $html = '<div class="field mb-3' . ($hasError ? ' has-error' : '') . '">';
    $html .= '<label class="form-label" for="' . e($id) . '">' . e($label) . ($required ? '' : ' <span class="optional">(optional)</span>') . '</label>';
    if (($o['hint'] ?? '') !== '') {
        $html .= '<p class="form-text hint" id="' . e($id) . '-hint">' . e($o['hint']) . '</p>';
    }
    $html .= $control;
    $html .= '<p class="invalid-feedback field-error" id="' . e($id) . '-error" aria-live="polite">' . ($hasError ? e($errors[$name]) : '') . '</p>';
    return $html . '</div>';
}

function html_attrs(array $attrs): string
{
    $out = '';
    foreach ($attrs as $k => $v) {
        if ($v === false || $v === null) {
            continue;
        }
        $out .= $v === true ? ' ' . e($k) : ' ' . e($k) . '="' . e($v) . '"';
    }
    return $out;
}

/** @param array<string|int, string> $options value => label; nested arrays become <optgroup> */
function select_options(array $options, string $selected, ?string $placeholder): string
{
    $html = $placeholder !== null ? '<option value="">' . e($placeholder) . '</option>' : '';
    foreach ($options as $value => $label) {
        if (is_array($label)) {
            $html .= '<optgroup label="' . e($value) . '">' . select_options($label, $selected, null) . '</optgroup>';
            continue;
        }
        $sel = (string) $value === $selected ? ' selected' : '';
        $html .= '<option value="' . e($value) . '"' . $sel . '>' . e($label) . '</option>';
    }
    return $html;
}

function form_alert(array $state): string
{
    if (empty($state['message'])) {
        return '';
    }
    return '<div class="alert alert-danger" role="alert" tabindex="-1" data-focus-on-load>' . e($state['message']) . '</div>';
}

function icon(string $name, string $class = 'icon'): string
{
    // The stroke settings are set here, on the icon itself, and not only in the sprite's own <style>:
    // phone Chrome did not apply that <style> through <use>, so icons drew as black fills and the
    // line-only ones (Reports, the Settings spokes) vanished.
    return '<svg class="' . e($class) . '" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><use href="' . e(asset('icons.svg')) . '#' . e($name) . '"></use></svg>';
}

/**
 * The "Filters" toggle shown above a filter form at phone width (the form itself stays as it was).
 * $active lists the chosen values in plain words; the toggle counts them and names them, so a
 * filtered list never looks complete. Hidden on desktop by CSS, where the form is always open.
 */
function filter_toggle(string $formId, array $active): string
{
    $active = array_values(array_filter($active, fn($v) => $v !== null && $v !== ''));
    $n = count($active);
    $html = '<div class="filter-toggle-bar">'
        . '<button type="button" class="btn btn-secondary btn-sm filters-toggle" aria-expanded="false" aria-controls="' . e($formId) . '" data-filters-toggle>'
        . icon('search') . '<span>Filters</span>'
        . ($n ? '<span class="filter-count" aria-label="' . e($n . ' on') . '">' . $n . '</span>' : '')
        . '</button>';
    if ($n) {
        $html .= '<p class="filter-active">Showing: ' . e(implode(', ', $active)) . '</p>';
    }
    return $html . '</div>';
}
