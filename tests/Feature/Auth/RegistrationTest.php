<?php

test('registration screen can be rendered', function () {
    $response = $this->get('/register');

    $response->assertStatus(200);
});

test('new users can register', function () {
    $response = $this->post('/register', [
        'name' => 'Test',
        'last_name' => 'User',
        'email' => 'test@example.com',
        'birthdate' => '2000-01-01',
        'sex' => 'F',
        'contact' => '09123456789',
        'address' => 'Test address',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => 'on',
    ]);

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $this->assertDatabaseHas('users', [
        'name' => 'Test',
        'surname' => 'User',
        'email' => 'test@example.com',
    ]);
    $this->assertDatabaseHas('patients', [
        'first_name' => 'Test',
        'last_name' => 'User',
        'doctor_id' => null,
    ]);
});
