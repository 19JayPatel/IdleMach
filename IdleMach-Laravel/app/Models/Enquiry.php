<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Enquiry extends Model
{
    public const STATUSES = ['pending', 'read', 'resolved'];

    protected $fillable = ['submission', 'name', 'email', 'subject', 'message'];
}
