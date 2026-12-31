/* Made-up log entries for the demo: a small shop whose payment service goes down one afternoon. */
(function () {
    'use strict';

    var entries = [];

    function add(time, level, message, details, exception) {
        entries.push({ time: '2026-12-' + time, level: level, message: message, details: details || null, exception: exception || null });
    }

    var V = '/var/www/vendor/laravel/framework/src/Illuminate/';

    // Every request ends in the same framework steps.
    var tail = [
        [V + 'Routing/Controller.php', 54, 'Illuminate\\Routing\\Controller->callAction()'],
        [V + 'Routing/ControllerDispatcher.php', 43, 'Illuminate\\Routing\\ControllerDispatcher->dispatch()'],
        [V + 'Routing/Route.php', 265, 'Illuminate\\Routing\\Route->runController()'],
        [V + 'Pipeline/Pipeline.php', 169, 'Illuminate\\Pipeline\\Pipeline->then()'],
        [V + 'Foundation/Http/Kernel.php', 144, 'Illuminate\\Foundation\\Http\\Kernel->handle()'],
        ['/var/www/public/index.php', 17, 'Illuminate\\Foundation\\Application->handleRequest()'],
    ];

    var declined = {
        type: 'App\\Exceptions\\CardDeclined', file: '/var/www/app/Services/Checkout.php', line: 88,
        steps: [
            ['/var/www/app/Services/Checkout.php', 61, 'App\\Services\\Checkout->charge()'],
            ['/var/www/app/Http/Controllers/OrderController.php', 41, 'App\\Services\\Checkout->pay()'],
        ].concat(tail),
    };
    var timeout = {
        type: 'Illuminate\\Http\\Client\\ConnectionException', file: V + 'Http/Client/PendingRequest.php', line: 1037,
        steps: [
            [V + 'Http/Client/PendingRequest.php', 942, 'Illuminate\\Http\\Client\\PendingRequest->send()'],
            [V + 'Http/Client/PendingRequest.php', 804, 'Illuminate\\Http\\Client\\PendingRequest->post()'],
            ['/var/www/app/Services/Checkout.php', 79, 'App\\Services\\PaymentClient->charge()'],
            ['/var/www/app/Http/Controllers/OrderController.php', 41, 'App\\Services\\Checkout->pay()'],
        ].concat(tail),
    };
    var missingTable = {
        type: 'Illuminate\\Database\\QueryException', file: V + 'Database/Connection.php', line: 825,
        steps: [
            [V + 'Database/Connection.php', 779, 'Illuminate\\Database\\Connection->runQueryCallback()'],
            [V + 'Database/Query/Builder.php', 3106, 'Illuminate\\Database\\Connection->select()'],
            ['/var/www/app/Http/Controllers/InvoiceController.php', 24, 'Illuminate\\Database\\Eloquent\\Builder->get()'],
        ].concat(tail),
    };
    var nullUser = {
        type: 'ErrorException', file: '/var/www/app/Http/Controllers/AccountController.php', line: 33,
        steps: [
            [V + 'Foundation/Bootstrap/HandleExceptions.php', 256, 'Illuminate\\Foundation\\Bootstrap\\HandleExceptions->handleError()'],
            ['/var/www/app/Http/Controllers/AccountController.php', 33, 'App\\Http\\Controllers\\AccountController->show()'],
        ].concat(tail),
    };

    add('14 06:02:11', 'info', 'Queue worker started');
    add('14 07:15:40', 'info', 'Order 1021 placed', { order: 1021, total: 48.5 });
    add('14 08:03:27', 'debug', 'Cache miss for key settings:global');
    add('14 09:41:02', 'info', 'User 88 signed in');
    add('14 10:12:55', 'warning', 'Slow query: 1840 ms on orders', { ms: 1840, table: 'orders' });
    add('14 11:30:18', 'info', 'Order 1022 placed', { order: 1022, total: 19 });
    add('14 13:05:09', 'error', 'Card declined for order 1023', { order: 1023, reason: 'insufficient_funds' }, declined);
    add('14 14:22:36', 'info', 'Sent receipt to user 88');
    add('14 16:48:01', 'info', 'Order 1024 placed', { order: 1024, total: 132 });
    add('14 18:20:44', 'debug', 'Query ran in 12 ms');
    add('14 19:09:13', 'notice', 'Password changed for user 42');
    add('14 22:00:00', 'info', 'Nightly backup finished', { size_mb: 412 });
    add('15 02:14:39', 'info', 'Queue worker started');
    add('15 06:31:20', 'info', 'User 42 signed in');
    add('15 08:17:52', 'info', 'Order 1025 placed', { order: 1025, total: 75.25 });
    add('15 09:02:06', 'debug', 'Cache miss for key products:featured');
    add('15 09:58:31', 'warning', 'Disk almost full', { free_mb: 120, disk: '/dev/sda1' });
    add('15 10:44:12', 'error', "SQLSTATE[42S02]: Base table or view not found: 1146 Table 'shop.invoices' doesn't exist", { userId: 42 }, missingTable);
    add('15 10:44:58', 'error', "SQLSTATE[42S02]: Base table or view not found: 1146 Table 'shop.invoices' doesn't exist", { userId: 88 }, missingTable);
    add('15 11:20:07', 'notice', 'Migration 2026_12_15_create_invoices_table finished');
    add('15 11:52:40', 'info', 'Order 1026 placed', { order: 1026, total: 22 });

    // The payment service slows down, then stops answering.
    add('15 13:01:14', 'warning', 'Payment retry 1 for order 1027', { order: 1027 });
    add('15 13:01:19', 'warning', 'Payment retry 2 for order 1027', { order: 1027 });
    add('15 13:01:29', 'error', 'Payment request timed out after 10 seconds', { order: 1027 }, timeout);
    add('15 13:04:03', 'warning', 'Payment retry 1 for order 1028', { order: 1028 });
    add('15 13:04:13', 'error', 'Payment request timed out after 10 seconds', { order: 1028 }, timeout);
    add('15 13:06:47', 'critical', 'Payment service is down', { failed: 6, since: '13:01' });
    add('15 13:07:30', 'error', 'Payment request timed out after 10 seconds', { order: 1029 }, timeout);
    add('15 13:09:12', 'error', 'Payment request timed out after 10 seconds', { order: 1030 }, timeout);
    add('15 13:12:55', 'warning', 'Payment retry 1 for order 1031', { order: 1031 });
    add('15 13:13:05', 'error', 'Payment request timed out after 10 seconds', { order: 1031 }, timeout);
    add('15 13:20:41', 'critical', 'Payment service is down', { failed: 11, since: '13:01' });
    add('15 13:38:02', 'error', 'Payment request timed out after 10 seconds', { order: 1032 }, timeout);
    add('15 13:52:26', 'error', 'Payment request timed out after 10 seconds', { order: 1033 }, timeout);
    add('15 14:10:09', 'notice', 'Payment service is back', { minutes_down: 69 });
    add('15 14:11:33', 'info', 'Order 1027 paid after retry', { order: 1027 });
    add('15 14:11:35', 'info', 'Order 1028 paid after retry', { order: 1028 });
    add('15 15:26:18', 'info', 'Sent receipt to user 131');

    add('15 18:40:50', 'info', 'Order 1034 placed', { order: 1034, total: 64 });
    add('15 19:33:21', 'debug', 'Query ran in 9 ms');
    add('15 21:07:45', 'info', 'User 131 signed in');
    add('15 22:00:00', 'info', 'Nightly backup finished', { size_mb: 415 });
    add('16 01:48:16', 'info', 'Queue worker started');
    add('16 06:55:03', 'info', 'User 88 signed in');
    add('16 07:40:29', 'info', 'Order 1035 placed', { order: 1035, total: 18.75 });
    add('16 08:12:58', 'error', 'Attempt to read property "name" on null', { userId: null, url: '/account' }, nullUser);
    add('16 08:13:10', 'error', 'Attempt to read property "name" on null', { userId: null, url: '/account' }, nullUser);
    add('16 09:05:37', 'warning', 'Slow query: 2210 ms on orders', { ms: 2210, table: 'orders' });
    add('16 10:18:44', 'info', 'Order 1036 placed', { order: 1036, total: 240 });
    add('16 10:19:02', 'info', 'Sent receipt to user 88');
    add('16 11:47:15', 'error', 'Card declined for order 1037', { order: 1037, reason: 'expired_card' }, declined);
    add('16 12:30:00', 'debug', 'Cache miss for key settings:global');
    add('16 13:14:26', 'info', 'Order 1038 placed', { order: 1038, total: 36 });
    add('16 14:02:09', 'warning', 'Login failed 5 times for user 204', { ip: '203.0.113.9' });
    add('16 15:29:51', 'error', 'Card declined for order 1039', { order: 1039, reason: 'insufficient_funds' }, declined);
    add('16 16:08:33', 'info', 'Order 1040 placed', { order: 1040, total: 88 });
    add('16 16:43:09', 'info', 'Sent receipt to user 42');

    window.LOG_LENS_DEMO = entries;
})();
