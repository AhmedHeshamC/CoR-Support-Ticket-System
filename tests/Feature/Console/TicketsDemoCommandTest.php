<?php

it('runs the demo command and prints the four ticket ids', function () {
    $this->artisan('tickets:demo')
        ->assertSuccessful()
        ->expectsOutputToContain('T001')
        ->expectsOutputToContain('T002')
        ->expectsOutputToContain('T003')
        ->expectsOutputToContain('T004');
});
