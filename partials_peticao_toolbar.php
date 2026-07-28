<?php
/** @var string $editor_id */
if (!function_exists('e')) {
    function e(?string $string): string
    {
        return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
    }
}

$editor_id = $editor_id ?? '';
?>
<div class="editor-toolbar" aria-label="Ferramentas do editor">
    <button type="button" class="tool-btn" title="Negrito" onmousedown="event.preventDefault()" onclick="execEditorCommand('<?= e($editor_id) ?>', 'bold')">
        <i class="fas fa-bold"></i>
    </button>
    <button type="button" class="tool-btn" title="Italico" onmousedown="event.preventDefault()" onclick="execEditorCommand('<?= e($editor_id) ?>', 'italic')">
        <i class="fas fa-italic"></i>
    </button>
    <button type="button" class="tool-btn" title="Sublinhado" onmousedown="event.preventDefault()" onclick="execEditorCommand('<?= e($editor_id) ?>', 'underline')">
        <i class="fas fa-underline"></i>
    </button>
    <span class="tool-separator"></span>
    <button type="button" class="tool-btn" title="Titulo" onmousedown="event.preventDefault()" onclick="setEditorBlock('<?= e($editor_id) ?>', 'h2')">
        <i class="fas fa-heading"></i>
    </button>
    <button type="button" class="tool-btn" title="Paragrafo" onmousedown="event.preventDefault()" onclick="setEditorBlock('<?= e($editor_id) ?>', 'p')">
        <i class="fas fa-paragraph"></i>
    </button>
    <span class="tool-separator"></span>
    <button type="button" class="tool-btn" title="Lista" onmousedown="event.preventDefault()" onclick="execEditorCommand('<?= e($editor_id) ?>', 'insertUnorderedList')">
        <i class="fas fa-list-ul"></i>
    </button>
    <button type="button" class="tool-btn" title="Lista numerada" onmousedown="event.preventDefault()" onclick="execEditorCommand('<?= e($editor_id) ?>', 'insertOrderedList')">
        <i class="fas fa-list-ol"></i>
    </button>
    <span class="tool-separator"></span>
    <button type="button" class="tool-btn" title="Alinhar a esquerda" onmousedown="event.preventDefault()" onclick="execEditorCommand('<?= e($editor_id) ?>', 'justifyLeft')">
        <i class="fas fa-align-left"></i>
    </button>
    <button type="button" class="tool-btn" title="Centralizar" onmousedown="event.preventDefault()" onclick="execEditorCommand('<?= e($editor_id) ?>', 'justifyCenter')">
        <i class="fas fa-align-center"></i>
    </button>
    <button type="button" class="tool-btn" title="Alinhar a direita" onmousedown="event.preventDefault()" onclick="execEditorCommand('<?= e($editor_id) ?>', 'justifyRight')">
        <i class="fas fa-align-right"></i>
    </button>
    <button type="button" class="tool-btn" title="Justificar" onmousedown="event.preventDefault()" onclick="execEditorCommand('<?= e($editor_id) ?>', 'justifyFull')">
        <i class="fas fa-align-justify"></i>
    </button>
    <span class="tool-separator"></span>
    <button type="button" class="tool-btn" title="Link" onmousedown="event.preventDefault()" onclick="createEditorLink('<?= e($editor_id) ?>')">
        <i class="fas fa-link"></i>
    </button>
    <button type="button" class="tool-btn" title="Limpar formato" onmousedown="event.preventDefault()" onclick="execEditorCommand('<?= e($editor_id) ?>', 'removeFormat')">
        <i class="fas fa-eraser"></i>
    </button>
</div>
