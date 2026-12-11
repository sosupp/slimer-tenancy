<?php
namespace Sosupp\SlimerTenancy\Services\Tenant;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Spatie\Permission\PermissionRegistrar;

class TenantResolverService
{

    protected $resolvedTenant = null;

    public function resolve(Request $request)
    {
        // dd(config('slimertenancy.enabled'));
        if(config('slimertenancy.enabled')){
            $useTenant = config('slimertenancy.tenant.model');
            // return null;
            if($this->resolvedTenant !== null){
                return $this->resolvedTenant;
            }

            $host = $request->getHost();

            // Normalize: strip leading "www." so www.miskoll.com resolves as miskoll.com
            if (str_starts_with($host, 'www.')) {
                $host = substr($host, 4);
            }

            // 1) Domain first (yourapp.com)
            $tenant = $useTenant::where('domain', $host)->first();

            if($tenant){
                $this->switchConnection($tenant);
                return $this->resolvedTenant = $tenant;
            }

            // 2) Subdomain (acme.yourapp.com)
            // $root = config('slimertenancy.root.domain');
            // if (!$tenant && str_ends_with($host, '.' . $root)) {
            //     $parts = explode('.', $host);
            //     $sub = $parts[0] ?? null;
            //     if ($sub && $sub !== 'www' && $sub !== $root) {
            //         // ...existing subdomain lookup
            //     }
            // }

            $parts = explode('.', $host);
            $sub = $parts[0] ?? null;
            if ($sub && $sub !== 'www' && $sub !== config('slimertenancy.root.domain')) {
                $tenant = $useTenant::where('subdomain', $sub)->first();
                // if ($tenant) return $tenant;
                // dd($host, $tenant, $sub, $useTenant);
                if($tenant){
                    $this->switchConnection($tenant);
                    return $this->resolvedTenant = $tenant;
                }
            }

            // 3) Path prefix (/t/{slug})
            if ($request->segment(1) === 't') {
                $slug = $request->segment(2);
                if ($slug) {
                    $tenant = $useTenant::where('slug', $slug)->first();
                    // if ($tenant) return $tenant;

                    if($tenant){
                        $this->switchConnection($tenant);
                        return $this->resolvedTenant = $tenant;
                    }
                }
            }

            // 4) Header
            if ($h = $request->header('X-Tenant')) {
                $tenant = $useTenant::where('slug', $h)->first();
                // if ($tenant) return $tenant;
                if($tenant){
                    $this->switchConnection($tenant);
                    return $this->resolvedTenant = $tenant;
                }
            }

            return $this->resolvedTenant;
        }

        return null;
    }

    private function switchConnection($tenant)
    {
        // dd($tenant);
        if($tenant){
            App::instance('tenant', $tenant);
            App::instance('tenantId', $tenant->id);

            // handle spatie permission cache keys
            Config::set('permission.cache.key', 'spatie.permission.cache.tenant_' . $tenant->id);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            config([
                'database.connections.tenant.schema' => $tenant->schema,
                'database.connections.tenant.search_path' => $tenant->schema . ',public',
            ]);

            config(['database.default' => 'tenant']);

            DB::purge('pgsql');
            DB::purge('tenant');
            DB::reconnect('tenant');
        }
    }
}
