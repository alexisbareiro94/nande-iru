<?php

test('login page returns a successful response', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});
