<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CrmAccessRole extends Model
{
    protected $table='crm_access_roles';
    protected $fillable=['name','name_ar','description','permissions','active'];
    public function users(): HasMany { return $this->hasMany(User::class,'access_role_id'); }
    protected $casts=['permissions'=>'array','active'=>'boolean'];
}
