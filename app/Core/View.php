<?php

namespace App\Core;

final class View
{
    public static function render(string $view, array $data = [], string $layout = 'layout'): void
    {
        if ($layout === 'layout') {
            $data = array_replace(ViewComposer::layoutData(), $data);
        }

        extract(TimeStorage::forView($data), EXTR_SKIP);

        ob_start();
        require BASE_PATH . '/app/Views/' . $view . '.php';
        $content = ob_get_clean();

        require BASE_PATH . '/app/Views/' . $layout . '.php';
    }
}
