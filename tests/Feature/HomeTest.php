<?php

it('responde correctamente en la página de inicio', function () {
    $this->get('/')->assertOk();
});
