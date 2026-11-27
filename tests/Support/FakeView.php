<?php

namespace Tests\Support;

/**
 * Vista mínima para los tests: no renderiza Smarty, devuelve el nombre del template.
 */
class FakeView
{
    public $fetched = [];

    public function fetch($template, $data = [])
    {
        $this->fetched[] = ['template' => $template, 'data' => $data];
        return 'tpl:' . basename((string) $template);
    }

    public function render($response, $template, $data = [])
    {
        $response->getBody()->write($this->fetch($template, $data));
        return $response;
    }
}
