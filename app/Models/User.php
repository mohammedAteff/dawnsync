<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
class User extends Authenticatable
{
    protected $fillable = ['username','display_name','email','password','timezone'];
    protected $hidden = ['password','totp_secret'];
    protected function casts(): array
    {
        return ['password'=>'hashed','totp_secret'=>'encrypted','suspended'=>'boolean','admin'=>'boolean','preferences'=>'array','epoch'=>'integer'];
    }
}
