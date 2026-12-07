<?php
/** Shared field markup for WEB registration and gift forms. No validation or persistence. */
final class PrismaFormFields
{
    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Options are internal presentation settings; retain each caller's limits and IDs. */
    public static function control(string $id, string $label, string $type, bool $required, string $descriptionId = '', array $options = [], bool $legacy = false): string
    {
        $safeId = self::escape($id);
        $labelClass = $legacy ? " class='position-absolute mb-0'" : '';
        $asterisk = $required ? ($legacy ? "<span class='req font-weight-bold'>*</span>" : "<span class='req ml-1'>*</span>") : '';
        $html = "<label".$labelClass." for='".$safeId."'><span class='camp'>".self::escape($label)."</span>".$asterisk."</label>";
        $attributes = " class='form-control' id='".$safeId."' name='".$safeId."'";
        foreach (['maxlength', 'pattern', 'autocomplete'] as $name) {
            if (isset($options[$name])) {
                $attributes .= ' '.$name."='".self::escape((string) $options[$name])."'";
            }
        }
        if (!empty($options['autofocus'])) {
            $attributes .= ' autofocus';
        }
        if ($required) {
            $attributes .= " required aria-required='true'";
        }
        if ($descriptionId !== '') {
            $attributes .= " aria-describedby='".self::escape($descriptionId)."'";
        }
        if ($type === 'textarea') {
            return $html."<textarea".$attributes.">".self::escape((string) ($options['value'] ?? ''))."</textarea>";
        }
        if (array_key_exists('value', $options)) {
            $attributes .= " value='".self::escape((string) $options['value'])."'";
        }
        return $html."<input type='".self::escape($type)."'".$attributes.">";
    }

    /** Legacy dropdown markup; option HTML comes only from repository-owned renderers. */
    public static function selector(string $id, string $label, string $optionsHtml, string $listId = '', string $errorId = '', bool $legacy = false): string
    {
        $wrapper = 'form-group field-wrap position-relative'.($legacy ? '' : ' p-1 w-100');
        $dropdown = 'select d-flex flex-column justify-content-center'.($legacy ? ' w-100' : '').' position-relative m-0';
        $list = 'select-list position-absolute'.($legacy ? '' : ' ps');
        $error = 'select_erroni'.($legacy ? ' d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white' : '');
        // BESCANVIA's legacy JS compares the exact initial selected text.
        // Do not append CURS's asterisk until its validator is harmonized.
        $asterisk = $legacy ? '' : "<span class='req ml-1'>*</span>";
        return "<div class='".$wrapper."'><div id='".self::escape($id)."' class='".$dropdown."'>"
            ."<span class='element-selected font-weight-normal w-100'>".self::escape($label).$asterisk."</span>"
            ."<ul".($listId !== '' ? " id='".self::escape($listId)."'" : '')." class='".$list."' style='display: none;'>".$optionsHtml."</ul>"
            ."<i class='fa triangle-inferior fa-angle-down position-absolute'></i></div>"
            .($errorId !== '' ? "<span id='".self::escape($errorId)."' class='".$error."'></span>" : '')
            ."</div>";
    }
}
