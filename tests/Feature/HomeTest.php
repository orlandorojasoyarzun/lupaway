<?php

it('responds successfully on the home page', function () {
    $this->get('/')->assertOk();
});
