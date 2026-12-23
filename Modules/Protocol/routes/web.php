<?php

use Illuminate\Support\Facades\Route;
use Modules\Protocol\Http\Controllers\ApprovalController;
use Modules\Protocol\Http\Controllers\ManagerApprovalController;
use Modules\Protocol\Http\Controllers\ProtocolRequestController;
use Modules\Protocol\Http\Controllers\Admin\{CaretakerMasterController,EmployeeBillReportController,PermissionController,VehicleMasterController,DriverMasterController,VehicleTypesController};
use Modules\Protocol\Http\Controllers\CommonController;


Route::group(['middleware' => ['web', 'auth'], 'prefix' => 'protocol', 'as' => 'protocol.'], function () {

    /*
    |--------------------------------------------------------------------------
    | Employee routes
    |--------------------------------------------------------------------------
    */  
    Route::middleware('can:protocol.my_requests')->group(function () {
        Route::get('/', [ProtocolRequestController::class, 'dashboard'])->name('dashboard');
        Route::get('/new', [ProtocolRequestController::class, 'create'])->name('requests.create');
        Route::get('/my-requests', [ProtocolRequestController::class, 'myRequests'])->name('requests.my');
        Route::get('/requests/{protocolRequest}', [ProtocolRequestController::class, 'show'])->name('requests.show');
        Route::get('/requests/{protocolRequest}/edit', [ProtocolRequestController::class, 'edit'])->name('requests.edit');
        Route::post('/requests', [ProtocolRequestController::class, 'storeCombined'])->name('requests.store');
        Route::put('/requests/{protocolRequest}', [ProtocolRequestController::class, 'update'])->name('requests.update');
    });

    /*
    |--------------------------------------------------------------------------
    | Protocol Staff / Admin routes
    |--------------------------------------------------------------------------
    */

    // Requests routes
    Route::middleware('can:protocol.protocol_requests')->group(function () {
        Route::get('/all-requests', [ApprovalController::class, 'allRequests'])->name('requests.all');
        Route::post('/all-requests/{protocolRequest}/ticket-files', [ApprovalController::class, 'storeTicketFiles'])->name('requests.ticket-files.store');
        Route::post('/requests/{protocolRequest}/bill', [ApprovalController::class, 'saveBill'])->name('requests.bill.save');
        Route::group(['prefix' => 'approval','as' => 'approval.',], function () {
            Route::get('/queue', [ApprovalController::class, 'queue'])->name('queue');
            Route::get('/queue/{protocolRequest}', [ApprovalController::class, 'review'])->name('review');
            Route::post('/queue/{protocolRequest}/decide', [ApprovalController::class, 'decide'])->name('decide');
            Route::put('/queue/{protocolRequest}/ticket-details', [ApprovalController::class, 'updateTicketDetails'])->name('ticket-details.update');
        });
    });

    Route::middleware(['permission:protocol.protocol_requests|protocol.my_requests|protocol.employee_bill_report'])->group(function () {
        Route::get('/requests/{protocolRequest}/bill', [ApprovalController::class, 'bill'])->name('requests.bill.show');
        Route::get('/requests/{protocolRequest}/bill/pdf', [ApprovalController::class, 'billPdf'])->name('requests.bill.pdf');
        Route::get('/guest-houses/{guestHouse}/rooms', [ApprovalController::class, 'guestHouseRooms'])->name('requests.guest-house-rooms');
            Route::get('/requests/{protocolRequest}/ticket-files', [ApprovalController::class, 'ticketFiles'])->name('requests.ticket-files.index');
        Route::get('/requests/{protocolRequest}/ticket-files/{ticketFile}', [ApprovalController::class, 'downloadTicketFile'])->name('requests.ticket-files.download');

        Route::group(['prefix' => 'approval','as' => 'approval.',], function () {
            Route::post('/queue/{protocolRequest}/assign', [ApprovalController::class, 'assign'])->name('assign');
        });

        // Manager routes
        Route::group(['prefix' => 'manager', 'as' => 'manager.'], function () {
            Route::get('/queue', [ManagerApprovalController::class, 'queue'])->name('queue');
            Route::get('/queue/{protocolRequest}', [ManagerApprovalController::class, 'review'])->name('review');
            Route::post('/queue/{protocolRequest}/decide', [ManagerApprovalController::class, 'decide'])->name('decide');
        });

         /*
        |--------------------------------------------------------------------------
        | Country,State And City list routes
        |--------------------------------------------------------------------------
        */
        Route::group(['prefix' => 'protocol'],function(){
            Route::get('/countries',[CommonController::class, 'getCountries'])->name('countries');
            Route::get('/states/{country_id}',[CommonController::class, 'getStates'])->name('states');
            Route::get('/cities/{state_id}',[CommonController::class, 'getCities'])->name('cities');
        });
    });

    

    Route::middleware('can:protocol.employee_bill_report')->group(function () {
        Route::get('/employee-bill-report', [EmployeeBillReportController::class, 'index'])->name('employee-bill-report.index');
        Route::post('/employee-bill-report/pdf', [EmployeeBillReportController::class, 'pdf'])->name('employee-bill-report.pdf');
        Route::post('/employee-bill-report/zip', [EmployeeBillReportController::class, 'zip'])->name('employee-bill-report.zip');
    });

    // Driver Master routes
    Route::middleware('can:protocol.driver_master')->group(function () {
        Route::resource('/driver-master', DriverMasterController::class)->except('show')->names('driver-master');
    });

    Route::middleware('can:protocol.caretaker_master')->group(function () {
        Route::resource('/caretaker-master', CaretakerMasterController::class)->except('show')->names('caretaker-master');
    });

    Route::middleware('can:protocol.recommended_booking')->group(function () {
        Route::get('/recommended_booking', [ApprovalController::class, 'recommendedRequests'])->name('recommended-booking');
    });

    // Vehicle Master routes
    Route::middleware('can:protocol.vehicle_master')->group(function () {
        Route::get('vehicle-master/{id}/edit', [VehicleMasterController::class, 'edit'])->name('vehicle-master.edit');
        Route::put('vehicle-master/{id}', [VehicleMasterController::class, 'update'])->name('vehicle-master.update');
        Route::delete('vehicle-master/{id}', [VehicleMasterController::class, 'destroy'])->name('vehicle-master.destroy');
        // edit/update/destroy are the explicit routes above
        Route::resource('vehicle-master', VehicleMasterController::class)->only(['index', 'create', 'store'])->names('vehicle-master');
        // Vehicle category routes remain disabled until their schema is available.
    });

    Route::middleware('can:protocol.vehicle_types')->group(function () {
        Route::resource('vehicle-types', VehicleTypesController::class)->only(['index', 'store', 'update'])->names('vehicle-types');
    });

    // Permission routes
    Route::middleware('can:protocol.permissions')->group(function(){
        Route::get('/permissions', [PermissionController::class, 'permissions'])->name('permissions');
        Route::get('/permissions/employee/{employee}', [PermissionController::class, 'show']);
        Route::post('/permissions/employee/{employee}', [PermissionController::class, 'update']);
    });

});


