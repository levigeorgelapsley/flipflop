<?php
declare(strict_types=1);

/** Split rows into pages. Returns [rows on this page, page number, page count, total]. */
function paginate(array $rows, int $perPage = 25): array
{
    $total = count($rows);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($pages, max(1, (int) query_param('page', '1')));
    return [array_slice($rows, ($page - 1) * $perPage, $perPage), $page, $pages, $total];
}

function pager_html(int $page, int $pages, int $total, string $path, string $noun = 'records'): string
{
    $params = $_GET;
    $html = '<nav class="pager d-flex flex-wrap gap-2 align-items-center justify-content-between mt-3" aria-label="Pages"><span class="text-body-secondary">' . e($total) . ' ' . e($noun) . '</span>';
    if ($pages > 1) {
        $html .= '<ul class="pagination mb-0">';
        $html .= $page > 1
            ? '<li class="page-item"><a class="page-link" href="' . e(url($path, ['page' => $page - 1] + $params)) . '">Previous</a></li>'
            : '<li class="page-item disabled"><span class="page-link">Previous</span></li>';
        $html .= '<li class="page-item active" aria-current="page"><span class="page-link">Page ' . e($page) . ' of ' . e($pages) . '</span></li>';
        $html .= $page < $pages
            ? '<li class="page-item"><a class="page-link" href="' . e(url($path, ['page' => $page + 1] + $params)) . '">Next</a></li>'
            : '<li class="page-item disabled"><span class="page-link">Next</span></li>';
        $html .= '</ul>';
    }
    return $html . '</nav>';
}

/** Back link at the top of detail and form pages. */
function back_link(string $path, string $label): string
{
    return '<a class="back d-inline-flex align-items-center gap-1 mb-2" href="' . e(url($path)) . '">' . icon('arrow-left') . '<span>' . e($label) . '</span></a>';
}
