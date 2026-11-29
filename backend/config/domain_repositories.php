<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default repository implementation driver
    |--------------------------------------------------------------------------
    |
    | App\Domains\Foo\RepositoryContract\FooRepository
    | => App\Domains\Foo\Repository\FooEloquent
    |
    | Or with a domain override:
    |
    | => App\Domains\Foo\Repository\FooAnotherOrm
    |
    */

    'default_driver' => 'Eloquent',

    /*
    |--------------------------------------------------------------------------
    | Default container binding method
    |--------------------------------------------------------------------------
    |
    | Recommended default: bind
    | Override per domain when singleton semantics are explicitly desired.
    |
    */

    'binding_options' => ['bind', 'singleton'],

    'default_binding' => 'bind',

    /*
    |--------------------------------------------------------------------------
    | Domain-specific overrides
    |--------------------------------------------------------------------------
    */

    'domains' => [

        'Apartments' => [
            'binding' => 'singleton',
        ],
        'Transactions' => [
            'binding' => 'singleton',
        ],
    ],

];
