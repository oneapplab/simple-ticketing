<?php

namespace Yeknava\SimpleTicketing;

use Illuminate\Http\Request;
use Illuminate\Notifications\Notification;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Schema;

class Controller extends BaseController
{
    public function list() {
        if(!Schema::hasTable('simple_tickets')) {
            throw new \Exception("simple_tickets table not found! use php artisan migrate command first.");
        }
        return SimpleTicket::orderBy('id', 'desc')
            ->paginate(config('simple-ticketing.list_paginate', 15));
    }

    public function categories() {
        return config('simple-ticketing.categories');
    }

    public function priorities() {
        return config('simple-ticketing.priorities');
    }

    public function store(Request $request) {
        $rules = [
            'title' => ['nullable', 'string', 'max:100'],
            'body' => ['required','string','max:1000'],
            'category' => ['nullable','string','max:100'],
            'priority' => ['nullable','integer', 'digits:1'],
        ];

        $forceCheck = config('simple-ticketing.force_check_fields');
        if($forceCheck) {
            $categories = config('simple-ticketing.categories');
            $validCategories = '';
            foreach ($categories as $key=>$cat) {
                $validCategories .= $key===0 ? $cat['value'] : ','.$cat['value'];
            }
            $rules['category'] = ['required', 'in:'.$validCategories];

            $priorities = config('simple-ticketing.priorities');
            $validPriorities = '';
            foreach ($priorities as $key=>$pri) {
                $validPriorities .= $key===0 ? $pri['value'] : ','.$pri['value'];
            }
            $rules['priority'] = ['required', 'in:'.$validPriorities];
        }

        $requiredInfo = config('simple-ticketing.required_user_info');
        if(in_array('email', $requiredInfo)) {
            $rules['email'] = ['required', 'email'];
        }

        if(in_array('phone', $requiredInfo)) {
            $rules['phone'] = ['required', 'phone'];
        }

        $data = $request->validate($rules);
        $userId = auth()->user() ? auth()->user()->id : null;
        $storeInDb = config('simple-ticketing.store_in_database');

        if(!empty($storeInDb) && $storeInDb == true) {
            $st = SimpleTicket::makeNew($data, $userId);
        }

        $adminEmail = config('simple-ticketing.admin_email');
        if(!empty($adminEmail)) {
            Notification::route('mail', $adminEmail)
                ->notify(new TicketNotify($data));
        }

        return $storeInDb ? $st->id : 'success';
    }

    public function respond(Request $request, $id) {
        $refer = SimpleTicket::find($id);
        if(!$refer) {
            throw new \Exception('refer ticket did not found');
        }

        $rules = [
            'body' => ['required','string','max:1000'],
        ];

        $data = $request->validate($rules);
        $userId = auth()->user() ? auth()->user()->id : null;

        $refer->respond_message = $data['body'];
        $refer->respond_by_user_id = $userId;
        $refer->respond_via = 'app';

        if(config('simple-ticketing.respond_email_notify') && !empty($refer->email)) {
            Notification::route('mail', $refer->email)
                ->notify(new TicketNotify($data));

            $refer->respond_via = 'mail';
        }
        $refer->save();

        return $refer->id;
    }
}
