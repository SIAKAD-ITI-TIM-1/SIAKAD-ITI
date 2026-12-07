<?php

test('the root page redirects visitors to login', function () {
    $response = $this->get('/');

    $response->assertRedirect(route('login'));
});
