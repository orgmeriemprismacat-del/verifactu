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
        foreach (['maxlength', 'pattern'] as $name) {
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
}
