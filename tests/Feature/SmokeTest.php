<?php

it('serves the home page and the dashboard sign-in', function () {
    $this->get('/')->assertOk();
    $this->get('/dashboard/login')->assertOk();
});
