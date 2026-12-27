<?php

test('login page route loads successfully without access code input', function () {
    $this->get('/login')
        ->assertOk()
        ->assertDontSee('name="access_code"', false)
        ->assertDontSee('Kode akses');
});

test('password reset request route is registered', function () {
    $this->assertNotNull(route('password.request'));
});
