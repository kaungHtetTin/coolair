<?php
if (filter_var(env('SEED_SUPERADMIN',true),FILTER_VALIDATE_BOOL)) {
    $initial=\App\Services\InitialSuperadmin::seed([
        'name'=>env('SEED_SUPERADMIN_NAME','Superadmin'),
        'username'=>env('SEED_SUPERADMIN_USERNAME','superadmin'),
        'password'=>env('SEED_SUPERADMIN_PASSWORD',''),
    ]);
    if ($initial) {
        echo "Initial Superadmin created. Username: ".$initial['username']."\n";
        if ($initial['generated_password']) echo "Initial password (shown once): ".$initial['generated_password']."\n";
        else echo "Password set from SEED_SUPERADMIN_PASSWORD.\n";
    } else echo "Initial Superadmin seed skipped: existing accounts preserved.\n";
}
