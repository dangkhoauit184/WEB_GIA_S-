<?php

/** @var \CodeIgniter\Router\RouteCollection $routes */
$routes->get('api/communication/notifications', '\App\Modules\Communication\Features\Notifications\NotificationsController::index');
$routes->get('api/communication/notifications/admin-summary', '\App\Modules\Communication\Features\Notifications\NotificationsController::adminSummary');
$routes->get('api/communication/notifications/email-stats', '\App\Modules\Communication\Features\Notifications\NotificationsController::emailStats');
$routes->get('api/communication/notifications/email-queue', '\App\Modules\Communication\Features\Notifications\NotificationsController::emailQueue');
$routes->post('api/communication/notifications/email-queue/run', '\App\Modules\Communication\Features\Notifications\NotificationsController::runEmailQueue');
$routes->post('api/communication/notifications/email-queue/prune-virtual', '\App\Modules\Communication\Features\Notifications\NotificationsController::pruneVirtualEmails');
$routes->post('api/communication/notifications/email-queue/(:num)/send', '\App\Modules\Communication\Features\Notifications\NotificationsController::sendEmailItem/$1');
$routes->delete('api/communication/notifications/email-queue/(:num)', '\App\Modules\Communication\Features\Notifications\NotificationsController::removeEmailItem/$1');
$routes->post('api/communication/notifications', '\App\Modules\Communication\Features\Notifications\NotificationsController::create');
$routes->post('api/communication/notifications/read-all', '\App\Modules\Communication\Features\Notifications\NotificationsController::readAll');
$routes->post('api/communication/notifications/(:num)/read', '\App\Modules\Communication\Features\Notifications\NotificationsController::markRead/$1');
$routes->put('api/communication/notifications/(:num)/read', '\App\Modules\Communication\Features\Notifications\NotificationsController::markRead/$1');
