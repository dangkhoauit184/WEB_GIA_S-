<?php

/** @var \CodeIgniter\Router\RouteCollection $routes */
$staff='\App\Modules\Administration\Features\Staff\StaffController::';
$routes->get('api/administration/staff/avatars/([a-f0-9]{64})\.jpg',$staff.'serveAvatar/$1');
$routes->get('api/administration/staff',$staff.'index');
$routes->post('api/administration/staff',$staff.'create');
$routes->get('api/administration/staff/(:num)/profile',$staff.'profile/$1');
$routes->put('api/administration/staff/(:num)/profile',$staff.'updateProfile/$1');
$routes->post('api/administration/staff/(:num)/avatar',$staff.'uploadAvatar/$1');
$routes->delete('api/administration/staff/(:num)/avatar',$staff.'deleteAvatar/$1');
$routes->put('api/administration/staff/(:num)/public-visibility',$staff.'publicVisibility/$1');
