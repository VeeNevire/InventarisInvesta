<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Transaction Editing
    |--------------------------------------------------------------------------
    |
    | Lets recorded incoming and outgoing transactions be edited, to fix data
    | entry mistakes while the application is still in development. It is on
    | by default everywhere except production; once launched, mistakes are
    | corrected by cancelling the transaction instead.
    |
    */

    'transaction_editing' => (bool) env('TRANSACTION_EDITING_ENABLED', env('APP_ENV', 'production') !== 'production'),

];
