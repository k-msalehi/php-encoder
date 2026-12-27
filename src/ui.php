<?php
declare(strict_types=1);

/**
 * Small HTML helpers shared by the views.
 */

function icon(string $name, int $size = 18): string
{
    $paths = [
        'home' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9.5 21v-6h5v6"/>',
        'lock' => '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/><circle cx="12" cy="15.5" r="1.3"/>',
        'box' => '<path d="M12 2.8 21 7.5v9L12 21.2 3 16.5v-9Z"/><path d="M3.3 7.6 12 12.2l8.7-4.6"/><path d="M12 12.2v9"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l8.5-8.5"/><path d="M16 7l2.5 2.5"/><path d="M13.5 9.5 16 12"/>',
        'book' => '<path d="M4 4.5h6a3 3 0 0 1 3 3V21a2.5 2.5 0 0 0-2.5-2.5H4Z"/><path d="M20 4.5h-6a3 3 0 0 0-3 3V21a2.5 2.5 0 0 1 2.5-2.5H20Z"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.87l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.7 1.7 0 0 0-1.87-.34 1.7 1.7 0 0 0-1 1.55V21a2 2 0 1 1-4 0v-.09a1.7 1.7 0 0 0-1.1-1.55 1.7 1.7 0 0 0-1.87.34l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-1.55-1H3a2 2 0 1 1 0-4h.09A1.7 1.7 0 0 0 4.6 8.9a1.7 1.7 0 0 0-.34-1.87l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.7 1.7 0 0 0 1.87.34H9a1.7 1.7 0 0 0 1-1.55V3a2 2 0 1 1 4 0v.09a1.7 1.7 0 0 0 1 1.55 1.7 1.7 0 0 0 1.87-.34l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.7 1.7 0 0 0-.34 1.87V9a1.7 1.7 0 0 0 1.55 1H21a2 2 0 1 1 0 4h-.09a1.7 1.7 0 0 0-1.51 1Z"/>',
        'download' => '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M4 20h16"/>',
        'plus' => '<path d="M12 5v14"/><path d="M5 12h14"/>',
        'copy' => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'trash' => '<path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13h10l1-13"/><path d="M10 11v5"/><path d="M14 11v5"/>',
        'folder' => '<path d="M3 6a2 2 0 0 1 2-2h4l2 2.5h8a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/>',
        'file' => '<path d="M6 3h8l4 4v14H6Z"/><path d="M14 3v4h4"/>',
        'check' => '<path d="m5 12.5 4.5 4.5L19 7"/>',
        'alert' => '<path d="M12 3 2.5 20h19Z"/><path d="M12 9v5"/><circle cx="12" cy="17" r=".6"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6"/><circle cx="12" cy="7.5" r=".6"/>',
        'logout' => '<path d="M10 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h5"/><path d="M15 8l4 4-4 4"/><path d="M19 12H9"/>',
        'arrow' => '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
        'edit' => '<path d="M4 20h4l11-11a2.8 2.8 0 0 0-4-4L4 16Z"/><path d="m13.5 6.5 4 4"/>',
        'eye' => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'shield' => '<path d="M12 3 4 6v6c0 4.5 3.4 7.6 8 9 4.6-1.4 8-4.5 8-9V6Z"/><path d="m8.5 12 2.5 2.5 4.5-5"/>',
        'code' => '<path d="m8 7-5 5 5 5"/><path d="m16 7 5 5-5 5"/><path d="m13.5 5-3 14"/>',
    ];
    $svg = $paths[$name] ?? $paths['info'];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $svg . '</svg>';
}

function nav_items(): array
{
    return [
        'dashboard' => ['Dashboard', 'home'],
        'encode' => ['Encode', 'lock'],
        'builds' => ['Builds', 'box'],
        'projects' => ['Projects', 'code'],
        'licenses' => ['Licenses & domains', 'key'],
        'guide' => ['License server guide', 'book'],
        'settings' => ['Settings', 'gear'],
    ];
}

function status_badge(string $status): string
{
    $label = ['active' => 'Active', 'expired' => 'Expired', 'revoked' => 'Revoked'][$status] ?? ucfirst($status);
    return '<span class="badge badge-' . e($status) . '">' . e($label) . '</span>';
}

function copy_button(string $value, string $label = 'Copy', string $class = 'btn btn-sm'): string
{
    return '<button type="button" class="' . e($class) . '" data-copy="' . e($value) . '">' . icon('copy', 15) . ' <span>' . e($label) . '</span></button>';
}

/** @param array<int, array> $nodes */
function render_tree_nodes(array $nodes, array $phpExt): string
{
    $html = '<ul class="tree">';
    foreach ($nodes as $n) {
        if ($n['type'] === 'dir') {
            $count = count_tree_files($n);
            $html .= '<li class="tree-item tree-dir-item">'
                . '<label class="tree-row"><input type="checkbox" class="tree-cb tree-dir" name="dirs[]" value="' . e($n['rel']) . '" data-path="' . e($n['rel']) . '" checked>'
                . '<span class="tree-ico">' . icon('folder', 16) . '</span>'
                . '<span class="tree-name">' . e($n['name']) . '</span>'
                . '<span class="tree-meta">' . $count . ' file' . ($count === 1 ? '' : 's') . '</span></label>';
            if (!empty($n['children'])) {
                $html .= render_tree_nodes($n['children'], $phpExt);
            }
            $html .= '</li>';
        } else {
            $ext = strtolower(pathinfo($n['name'], PATHINFO_EXTENSION));
            $isPhp = in_array($ext, $phpExt, true);
            $html .= '<li class="tree-item tree-file-item">'
                . '<label class="tree-row"><input type="checkbox" class="tree-cb tree-file" name="sel[]" value="' . e($n['rel']) . '" data-path="' . e($n['rel']) . '" data-php="' . ($isPhp ? '1' : '0') . '" checked>'
                . '<span class="tree-ico">' . icon('file', 16) . '</span>'
                . '<span class="tree-name">' . e($n['name']) . '</span>'
                . ($isPhp ? '<span class="badge badge-encode">encrypt</span>' : '<span class="badge badge-copy">copy</span>')
                . '<span class="tree-meta">' . e(format_bytes((int)$n['size'])) . '</span></label>'
                . '</li>';
        }
    }
    return $html . '</ul>';
}

function count_tree_files(array $node): int
{
    if ($node['type'] === 'file') {
        return 1;
    }
    $n = 0;
    foreach ($node['children'] ?? [] as $c) {
        $n += count_tree_files($c);
    }
    return $n;
}

function license_domains_chips(array $domains, int $max = 3): string
{
    if (!$domains) {
        return '<span class="muted">Any domain</span>';
    }
    $html = '<span class="chips">';
    foreach (array_slice($domains, 0, $max) as $d) {
        $html .= '<span class="chip">' . e($d) . '</span>';
    }
    if (count($domains) > $max) {
        $html .= '<span class="chip chip-more">+' . (count($domains) - $max) . '</span>';
    }
    return $html . '</span>';
}
