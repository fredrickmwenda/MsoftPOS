<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Keygen\Keygen;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Unit;
use App\Models\Tax;
use App\Models\Warehouse;
use App\Models\Supplier;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Product_Warehouse;
use App\Models\Product_Supplier;
use App\Models\CustomField;

use DNS1D;
use App\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Validation\Rule;

use App\Models\Variant;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\ProductPurchase;
use App\Models\Payment;
use App\Traits\TenantInfo;
use App\Traits\CacheForget;
use Intervention\Image\Facades\Image;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ProductController extends Controller
{
    use CacheForget;
    use TenantInfo;

    private function isStaff(){
        return Auth::user()->roles->contains(function ($role) {
            return $role->id > 2;
        });
    }

    public function index()
    {



        if(Auth::user()->hasPermissionTo('products-index')){
            // $permissions = Auth::user()->permissions;
            // foreach ($permissions as $permission)

            //     $all_permission[] = $permission->name;
            // if(empty($all_permission))
            //     $all_permission[] = 'dummy text';
            // $role_id = $role->id;

            // Get all permission names from the user's roles
            $all_permission = Auth::user()->getAllPermissions();

            // Fallback if the user has no permissions yet (e.g., admin with no limits)
            if (empty($all_permission)) {
                $all_permission = ['dummy text'];
            }

            // For backward compatibility: use the first role's ID, or null
            $role_id = optional(Auth::user()->roles->first())->id;
            $numberOfProduct = DB::table('products')->where('is_active', true)->count();
            $custom_fields = CustomField::where([
                                ['belongs_to', 'product'],
                                ['is_table', true]
                            ])->pluck('name');
            $general_setting = \App\Models\GeneralSetting::latest()->first();

            $field_name = [];
            foreach($custom_fields as $fieldName) {
                $field_name[] = str_replace(" ", "_", strtolower($fieldName));
            }
            return view('backend.product.index', compact('all_permission', 'role_id', 'numberOfProduct', 'custom_fields', 'field_name', 'general_setting'));
        }
        else
            return redirect()->back()->with('not_permitted', 'Sorry! You are not allowed to access this module');
    }

    public function productData(Request $request)
    {
        $columns = array(
            2 => 'name',
            3 => 'code',
            4 => 'brand_id',
            5 => 'category_id',
            6 => 'shelf',
            7 => 'qty',
            8 => 'unit_id',
            9 => 'price',
            10 => 'cost',
            11 => 'stock_worth'
        );

        $totalData = DB::table('products')->where('is_active', true)->count();
        $totalFiltered = $totalData;

        if($request->input('length') != -1)
            $limit = $request->input('length');
        else
            $limit = $totalData;
        $start = $request->input('start');
        $order = 'products.'.$columns[$request->input('order.0.column')];
        $dir = $request->input('order.0.dir');
        //fetching custom fields data
        $custom_fields = CustomField::where([
                        ['belongs_to', 'product'],
                        ['is_table', true]
                    ])->pluck('name');
        $field_names = [];
        foreach($custom_fields as $fieldName) {
            $field_names[] = str_replace(" ", "_", strtolower($fieldName));
        }
        if(empty($request->input('search.value'))){
            $products = Product::with('category', 'brand', 'unit')->offset($start)
                        ->where('is_active', true)
                        ->limit($limit)
                        ->orderBy($order,$dir)
                        ->get();
        }
        else
        {
            $search = $request->input('search.value');
            $q = Product::select('products.*')
                ->with('category', 'brand', 'unit', 'product_taxes')
                ->join('categories', 'products.category_id', '=', 'categories.id')
                ->leftjoin('brands', 'products.brand_id', '=', 'brands.id')
                ->where([
                    ['products.name', 'LIKE', "%{$search}%"],
                    ['products.is_active', true]
                ])
                ->orWhere([
                    ['products.code', 'LIKE', "%{$search}%"],
                    ['products.is_active', true]
                ])
                ->orWhere([
                    ['categories.name', 'LIKE', "%{$search}%"],
                    ['categories.is_active', true],
                    ['products.is_active', true]
                ])
                ->orWhere([
                    ['brands.title', 'LIKE', "%{$search}%"],
                    ['brands.is_active', true],
                    ['products.is_active', true]
                ]);
            //searching with custom field
            foreach ($field_names as $key => $field_name) {
                $q = $q->orwhere('products.' . $field_name, 'LIKE', "%{$search}%");
            }

            $q = $q->offset($start)
                ->limit($limit)
                ->orderBy($order,$dir);

            $products = $q->get();
            $totalFiltered = $q->count();

        }
        $data = array();
        if(!empty($products))
        {
            foreach ($products as $key=>$product)
            {
                $nestedData['id'] = $product->id;
                $nestedData['key'] = $key;
                $product_image = explode(",", $product->image);
                $product_image = htmlspecialchars($product_image[0]);
                if ($product_image && $product_image != 'zummXD2dvAtI.png') {
                    if (file_exists(public_path("images/product/small/" . $product_image))) {
                        $nestedData['image'] = '<img src="'.url('images/product/small/' . $product_image).'" height="80" width="80">';
                    } else {
                        $nestedData['image'] = '<img src="'.url('images/product/' . $product_image).'" height="80" width="80">';
                    }
                } else {
                    $nestedData['image'] = '<img src="'.url('images/zummXD2dvAtI.png').'" height="80" width="80">';
                }

                $nestedData['name'] = $product->name;
                $nestedData['code'] = $product->code;
                if($product->brand)
                    $nestedData['brand'] = $product->brand->title;
                else
                    $nestedData['brand'] = "N/A";
                $nestedData['category'] = $product->category->name;
                if($this->isStaff() && $product->type == 'standard') {
                    $nestedData['qty'] = Product_Warehouse::where([
                                                ['product_id', $product->id],
                                                ['warehouse_id', Auth::user()->warehouse_id]
                                            ])->sum('qty');
                }
                else
                    $nestedData['qty'] = $product->qty;

                if($product->unit_id)
                    $nestedData['unit'] = $product->unit->unit_name;
                else
                    $nestedData['unit'] = 'N/A';

                $nestedData['price'] = $product->price;
                $nestedData['cost'] = $product->cost;
                $nestedData['shelf'] = $product->shelf;
                if(config('currency_position') == 'prefix')
                    $nestedData['stock_worth'] = config('currency').' '.($nestedData['qty'] * $product->price).' / '.config('currency').' '.($nestedData['qty'] * $product->cost);
                else
                    $nestedData['stock_worth'] = ($nestedData['qty'] * $product->price).' '.config('currency').' / '.($nestedData['qty'] * $product->cost).' '.config('currency');

                //fetching custom fields data
                foreach($field_names as $field_name) {
                    $nestedData[$field_name] = $product->$field_name;
                }

                $nestedData['options'] = '<div class="btn-group">
                            <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">'.trans("file.action").'
                              <span class="caret"></span>
                              <span class="sr-only">Toggle Dropdown</span>
                            </button>
                            <ul class="dropdown-menu edit-options dropdown-menu-right dropdown-default" user="menu">
                            <li>
                                <button="type" class="btn btn-link view"><i class="fa fa-eye"></i> '.trans('file.View').'</button>
                            </li>';

                if(in_array("products-edit", $request['all_permission']))
                    $nestedData['options'] .= '<li>
                            <a href="'.route('products.edit', $product->id).'" class="btn btn-link"><i class="fa fa-edit"></i> '.trans('file.edit').'</a>
                        </li>';
                if(in_array("product_history", $request['all_permission']))
                    $nestedData['options'] .= \Form::open(["route" => "products.history", "method" => "GET"] ).'
                            <li>
                                <input type="hidden" name="product_id" value="'.$product->id.'" />
                                <button type="submit" class="btn btn-link"><i class="dripicons-checklist"></i> '.trans("file.Product History").'</button>
                            </li>'.\Form::close();
                if(in_array("print_barcode", $request['all_permission'])) {
                    $product_info = $product->code.' ('.$product->name.')';
                    $nestedData['options'] .= \Form::open(["route" => "product.printBarcode", "method" => "GET"] ).'
                        <li>
                            <input type="hidden" name="data" value="'.$product_info.'" />
                            <button type="submit" class="btn btn-link"><i class="dripicons-print"></i> '.trans("file.print_barcode").'</button>
                        </li>'.\Form::close();
                }
                if(in_array("products-delete", $request['all_permission']))
                    $nestedData['options'] .= \Form::open(["route" => ["products.destroy", $product->id], "method" => "DELETE"] ).'
                            <li>
                              <button type="submit" class="btn btn-link" onclick="return confirmDelete()"><i class="fa fa-trash"></i> '.trans("file.delete").'</button>
                            </li>'.\Form::close().'
                        </ul>
                    </div>';
                // data for product details by one click
                // 🟩 Handle multiple taxes
                if ($product->product_taxes && $product->product_taxes->count() > 0) {
                    $tax = $product->product_taxes->map(function ($t) {
                        return $t->name . ' (' . $t->rate . '%)';
                    })->implode(', ');
                } else {
                    $tax = "N/A";
                }

                // 🟩 Handle tax method
                if ($product->tax_method == 1)
                    $tax_method = trans('file.Exclusive');
                else
                    $tax_method = trans('file.Inclusive');

                // 🟩 Combine data for display
                $nestedData['product'] = array(
                    '["' . $product->type . '"',
                    '"' . $product->name . '"',
                    '"' . $product->code . '"',
                    '"' . $nestedData['brand'] . '"',
                    '"' . $nestedData['category'] . '"',
                    '"' . $nestedData['unit'] . '"',
                    '"' . $product->cost . '"',
                    '"' . $product->price . '"',
                    '"' . $tax . '"',
                    '"' . $tax_method . '"',
                    '"' . $product->alert_quantity . '"',
                    '"' . preg_replace('/\s+/S', " ", $product->product_details) . '"',
                    '"' . $product->id . '"',
                    '"' . $product->product_list . '"',
                    '"' . $product->variant_list . '"',
                    '"' . $product->qty_list . '"',
                    '"' . $product->price_list . '"',
                    '"' . $nestedData['qty'] . '"',
                    '"' . $product->image . '"',
                    '"' . $product->is_variant . '"]'
                );

                //$nestedData['imagedata'] = DNS1D::getBarcodePNG($product->code, $product->barcode_symbology);
                $data[] = $nestedData;
            }
        }
        $json_data = array(
            "draw"            => intval($request->input('draw')),
            "recordsTotal"    => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data"            => $data
        );

        echo json_encode($json_data);
    }

    public function create()
    {
        if (Auth::user()->hasPermissionTo('products-add')){
            $lims_product_list_without_variant = $this->productWithoutVariant();
            $lims_product_list_with_variant = $this->productWithVariant();
            $lims_brand_list = Brand::where('is_active', true)->get();
            $lims_category_list = Category::where('is_active', true)->get();
            $lims_unit_list = Unit::where('is_active', true)->get();
            $lims_tax_list = Tax::where('is_active', true)->get();
            $lims_warehouse_list = Warehouse::where('is_active', true)->get();
            $numberOfProduct = Product::where('is_active', true)->count();
            $custom_fields = CustomField::where('belongs_to', 'product')->get();

            // ------------------------------------------------------------------
            // LOAD VARIANT TYPES + THEIR VALUES
            //   variant_types: Color (id=1), Size (id=2)
            //   variants:      White, Black, ... (type_id=1) | S, M, L, ... (type_id=2)
            // ------------------------------------------------------------------
            $variant_type_values = DB::table('variant_types')
                ->orderBy('id')
                ->get()
                ->map(function ($type) {
                    $type->values = DB::table('variants')
                        ->where('variant_type_id', $type->id)
                        ->orderBy('id')
                        ->pluck('name')
                        ->values();
                    return $type;
                });

            return view('backend.product.create', compact(
                'lims_product_list_without_variant',
                'lims_product_list_with_variant',
                'lims_brand_list',
                'lims_category_list',
                'lims_unit_list',
                'lims_tax_list',
                'lims_warehouse_list',
                'numberOfProduct',
                'custom_fields',
                'variant_type_values'
            ));
        }
        else{
            return redirect()->back()->with('not_permitted', 'Sorry! You are not allowed to access this module');
        }
    }

    public function edit($id)
    {
        if (Auth::user()->hasPermissionTo('products-edit')) {
            $lims_product_list_without_variant = $this->productWithoutVariant();
            $lims_product_list_with_variant = $this->productWithVariant();
            $lims_brand_list = Brand::where('is_active', true)->get();
            $lims_category_list = Category::where('is_active', true)->get();
            $lims_unit_list = Unit::where('is_active', true)->get();
            $lims_tax_list = Tax::where('is_active', true)->get();
            $lims_product_data = Product::where('id', $id)->first();

            $cost  = (float) $lims_product_data->cost;
            $price = (float) $lims_product_data->price;
            $margin = (float) $lims_product_data->profit_margin;
            if ($cost > 0 && $price > 0) {
                $calculatedMargin = (($price - $cost) / $cost) * 100;
                if (round($calculatedMargin, 2) != round($margin, 2)) {
                    $lims_product_data->profit_margin = round($calculatedMargin, 2);
                }
            }

            if($lims_product_data->variant_option) {
                $lims_product_data->variant_option = json_decode($lims_product_data->variant_option);
                $lims_product_data->variant_value = json_decode($lims_product_data->variant_value);
            }
            $lims_product_variant_data = $lims_product_data->variant()->orderBy('position')->get();
            $lims_warehouse_list = Warehouse::where('is_active', true)->get();
            $noOfVariantValue = 0;
            $custom_fields = CustomField::where('belongs_to', 'product')->get();

            // ------------------------------------------------------------------
            // LOAD VARIANT TYPES + THEIR VALUES (same as create())
            // ------------------------------------------------------------------
            $variant_type_values = DB::table('variant_types')
                ->orderBy('id')
                ->get()
                ->map(function ($type) {
                    $type->values = DB::table('variants')
                        ->where('variant_type_id', $type->id)
                        ->orderBy('id')
                        ->pluck('name')
                        ->values();
                    return $type;
                });

            return view('backend.product.edit', compact(
                'lims_product_list_without_variant',
                'lims_product_list_with_variant',
                'lims_brand_list',
                'lims_category_list',
                'lims_unit_list',
                'lims_tax_list',
                'lims_product_data',
                'lims_product_variant_data',
                'lims_warehouse_list',
                'noOfVariantValue',
                'custom_fields',
                'variant_type_values'
            ));
        }
        else
            return redirect()->back()->with('not_permitted', 'Sorry! You are not allowed to access this module');
    }


    /**
     * ============================================================================
     * ProductController — UPDATED store() and updateProduct() methods
     * ============================================================================
     *
     * WHAT CHANGED IN THIS VERSION:
     *
     *   For products WITH variants (is_variant = 1):
     *
     *   1. Each variant combination's qty is AUTOMATICALLY stored in
     *      product_warehouse for every active warehouse — you no longer
     *      need to check the "Initial Stock" checkbox.
     *
     *   2. The product's qty field is AUTOMATICALLY set to the SUM of all
     *      variant combination qtys.
     *
     *      Example: if you create Polo with variants:
     *        White/S  qty=5
     *        White/M  qty=10
     *        Black/S  qty=3
     *      Then:
     *        - product_warehouse gets 3 rows (one per combo) with qty 5, 10, 3
     *        - products.qty = 5 + 10 + 3 = 18
     *
     *   For products WITHOUT variants:
     *      The original behavior is preserved (Initial Stock checkbox works
     *      as before via autoPurchase).
     *
     *   The old validation that required "warehouse stock == variant total"
     *   when both is_initial_stock and is_variant were checked is REMOVED —
     *   variant qtys ARE the stock, so there's nothing to validate against.
     *
     * INSTALL: Replace your store() and updateProduct() methods in
     *          app/Http/Controllers/ProductController.php with these two.
     * ============================================================================
     */


    /**
     * ============================================================================
     * ProductController — CORRECTED store() and updateProduct() methods
     * ============================================================================
     *
     * WHAT WAS WRONG:
     *   - For variant products, stock was being auto-written to EVERY active
     *     warehouse, ignoring the "variant_warehouse_id" dropdown on the form.
     *   - Result: variant qtys were duplicated across all warehouses and the
     *     user could not pick which warehouse should hold the variant stock.
     *
     * WHAT IS FIXED:
     *   - Variant stock is now written ONLY to the warehouse chosen in the
     *     "variant_warehouse_id" <select> on the form.
     *   - If the dropdown is missing or empty (e.g. only one warehouse exists),
     *     the controller auto-falls back to the first / only active warehouse.
     *   - On update, if the chosen warehouse changes, the old warehouse rows
     *     for the variants are removed so the stock physically "moves" to the
     *     new warehouse instead of being duplicated.
     *   - Non-variant "Initial Stock" logic is completely untouched and works
     *     exactly as before.
     *
     * INSTALL:
     *   Replace your existing store() and updateProduct() methods inside
     *   app/Http/Controllers/ProductController.php with the two methods below.
     * ============================================================================
     */


    /**
     * ============================================================================
     * store()
     * ============================================================================
     */
    public function store(Request $request)
    {
        $this->validate($request, [
            'type' => ['required', Rule::in(['standard', 'combo', 'digital', 'service'])],
            'code' => [
                'required', 'max:255',
                Rule::unique('products')->where(function ($query) {
                    return $query->where('is_active', 1);
                }),
            ],
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('products')->where(function ($query) {
                    return $query->where('is_active', 1);
                }),
            ]
        ]);

        // Build the combination matrix BEFORE json_encode() overwrites raw arrays
        $variant_combinations = [];
        if ($request->boolean('is_variant')) {
            $variant_combinations = $this->buildVariantCombinations($request->input('variant_value', []));
        }

        $data = $request->except('image', 'file');
        $data['product_barcode'] = $request->product_barcode;
        $data['box_barcode'] = $request->box_barcode;
        $wholesalePrice = (string) $request->input('wholesale_price', '0');
        $data['wholesale_price'] = number_format((float) $wholesalePrice, 2, '.', '');

        if (isset($data['is_variant'])) {
            $data['variant_option'] = json_encode($data['variant_option'] ?? []);
            $data['variant_value']  = json_encode($data['variant_value'] ?? []);
        } else {
            $data['variant_option'] = $data['variant_value'] = null;
        }
        $data['name'] = preg_replace('/[\n\r]/', "<br>", htmlspecialchars(trim($data['name'])));
        $data['slug'] = Str::slug($data['name'], '-');
        $data['slug'] = preg_replace('/[^A-Za-z0-9\-]/', '', $data['slug']);
        $data['slug'] = str_replace('\/', '/', $data['slug']);
        if ($data['type'] == 'combo') {
            $data['product_list'] = implode(",", $data['product_id'] ?? []);
            $data['variant_list'] = implode(",", $data['variant_id'] ?? []);
            $data['qty_list']     = implode(",", $data['product_qty'] ?? []);
            $data['price_list']   = implode(",", $data['unit_price'] ?? []);
            $data['cost'] = $data['unit_id'] = $data['purchase_unit_id'] = $data['sale_unit_id'] = 0;
        } elseif ($data['type'] == 'digital' || $data['type'] == 'service') {
            $data['cost'] = $data['unit_id'] = $data['purchase_unit_id'] = $data['sale_unit_id'] = 0;
        }

        $data['product_details'] = str_replace('"', '@', $data['product_details'] ?? '');
        $data['starting_date'] = $data['starting_date'] ?? null;
        $data['last_date'] = $data['last_date'] ?? null;

        if ($data['starting_date']) {
            $data['starting_date'] = date('Y-m-d', strtotime($data['starting_date']));
        }
        if ($data['last_date']) {
            $data['last_date'] = date('Y-m-d', strtotime($data['last_date']));
        }
        $data['is_active']     = true;
        $data['is_ecommerce']  = $request->boolean('is_ecommerce');
        $data['is_featured']   = $request->boolean('is_ecommerce');

        // Images
        $images = $request->image;
        $image_names = [];
        if ($images) {
            File::ensureDirectoryExists(public_path('images/product'));
            if (!File::exists(public_path('images/product/large'))) {
                File::makeDirectory(public_path('images/product/large'), 0777, true);
            }
            if (!File::exists(public_path('images/product/medium'))) {
                File::makeDirectory(public_path('images/product/medium'), 0777, true);
            }
            if (!File::exists(public_path('images/product/small'))) {
                File::makeDirectory(public_path('images/product/small'), 0777, true);
            }
            foreach ($images as $key => $image) {
                $ext = pathinfo($image->getClientOriginalName(), PATHINFO_EXTENSION);
                $imageName = date("Ymdhis") . ($key + 1) . '.' . $ext;
                if (!config('database.connections.saleprosaas_landlord')) {
                    $image->move(public_path('images/product'), $imageName);
                } else {
                    $imageName = $this->getTenantId() . '_' . $imageName;
                    $image->move(public_path('images/product'), $imageName);
                }
                foreach (['large', 'medium', 'small'] as $size) {
                    if (!file_exists(public_path("images/product/{$size}"))) {
                        mkdir(public_path("images/product/{$size}"), 0777, true);
                    }
                }
                $sourcePath = public_path('images/product/' . $imageName);
                $img_lg = Image::make($sourcePath)->fit(500, 500)->save(public_path('images/product/large/' . $imageName), 90);
                $img_md = Image::make($sourcePath)->fit(250, 250)->save(public_path('images/product/medium/' . $imageName), 100);
                $img_sm = Image::make($sourcePath)->fit(100, 100)->save(public_path('images/product/small/' . $imageName), 100);
                $image_names[] = $imageName;
            }
            $data['image'] = implode(",", $image_names);
        } else {
            $data['image'] = 'zummXD2dvAtI.png';
        }

        $file = $request->file;
        if ($file) {
            File::ensureDirectoryExists(public_path('product/files'));
            $ext = pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION);
            $fileName = time() . '_' . uniqid() . ($ext ? '.' . $ext : '');
            $file->move(public_path('product/files'), $fileName);
            $data['file'] = $fileName;
        }
        if (!isset($data['is_sync_disable']) && \Schema::hasColumn('products', 'is_sync_disable')) {
            $data['is_sync_disable'] = null;
        }
        $data['expiry_date'] = $request->expiry_date ? date('Y-m-d', strtotime($request->expiry_date)) : null;

        // For variant products, set qty to 0 initially — it will be updated to
        // the sum of variant qtys after the combinations are created.
        if (isset($data['is_variant'])) {
            $data['qty'] = 0;
        }

        $lims_product_data = Product::create($data);

        if ($request->has('tax_id') && is_array($request->tax_id)) {
            $lims_product_data->product_taxes()->sync($request->tax_id);
        }

        // Custom fields
        $custom_field_data = [];
        $custom_fields = CustomField::where('belongs_to', 'product')->select('name', 'type')->get();
        foreach ($custom_fields as $type => $custom_field) {
            $field_name = str_replace(' ', '_', strtolower($custom_field->name));
            if (isset($data[$field_name])) {
                if ($custom_field->type == 'checkbox' || $custom_field->type == 'multi_select') {
                    $custom_field_data[$field_name] = implode(",", $data[$field_name]);
                } else {
                    $custom_field_data[$field_name] = $data[$field_name];
                }
            }
        }
        if (count($custom_field_data)) {
            DB::table('products')->where('id', $lims_product_data->id)->update($custom_field_data);
        }

        if (!isset($data['is_batch'])) {
            $data['is_batch'] = null;
        } else {
            $data['is_batch'] = 1;
            $lims_product_batch_data = new ProductBatch();
            $lims_product_batch_data->product_id   = $lims_product_data->id;
            $lims_product_batch_data->batch_no     = $request->batch_no;
            $lims_product_batch_data->expired_date = $request->expired_date ? date('Y-m-d', strtotime($request->expired_date)) : null;
            $lims_product_batch_data->qty          = $lims_product_data->qty;
        }

        // =====================================================================
        // VARIANT CREATION — one product_variants row per COMBINATION
        // =====================================================================
        $variant_ids   = [];   // product_variants.id values
        $variant_qties = [];   // per-combo qty values
        $variant_total_qty = 0;

        if (isset($data['is_variant'])) {

            // Map each variant option (type NAME, e.g. "Color") to variant_types.id
            $variant_type_ids = [];
            if (!empty($request->input('variant_option'))) {
                $typeRows = DB::table('variant_types')
                    ->whereIn('name', (array)$request->input('variant_option'))
                    ->pluck('id', 'name');
                foreach ((array)$request->input('variant_option') as $i => $optName) {
                    $variant_type_ids[$i] = $typeRows[$optName] ?? null;
                }
            }

            foreach ($variant_combinations as $key => $combo) {
                $variant_name = implode('/', $combo);

                // variants table stores VALUES only -> firstOrCreate the value
                $lims_variant_data = Variant::where('name', $combo[0])->first();
                if (!$lims_variant_data) {
                    $lims_variant_data = new Variant;
                    $lims_variant_data->name = $combo[0];
                    if (!empty($variant_type_ids[0])) {
                        $lims_variant_data->variant_type_id = $variant_type_ids[0];
                    }
                    $lims_variant_data->save();
                }

                $variant_qty = isset($data['variant_qty'][$key]) ? (float)$data['variant_qty'][$key] : 0;

                $lims_product_variant_data = new ProductVariant;
                $lims_product_variant_data->product_id        = $lims_product_data->id;
                $lims_product_variant_data->variant_id         = $lims_variant_data->id;
                $lims_product_variant_data->position           = $key + 1;
                $lims_product_variant_data->name               = $variant_name;
                $lims_product_variant_data->item_code          = $data['item_code'][$key] ?? ($variant_name . '-' . $data['code']);
                $lims_product_variant_data->additional_cost    = $data['additional_cost'][$key] ?? 0;
                $lims_product_variant_data->additional_price   = $data['additional_price'][$key] ?? 0;
                $lims_product_variant_data->qty                = $variant_qty;
                $lims_product_variant_data->save();

                $variant_ids[]      = $lims_product_variant_data->id;
                $variant_qties[]    = $variant_qty;
                $variant_total_qty += $variant_qty;
            }

            // =================================================================
            // ✅ VARIANT STOCK — store ONLY in the selected warehouse
            //
            // The form sends "variant_warehouse_id" (the dropdown shown when
            // is_variant is checked).  If it is missing or empty (e.g. only
            // one warehouse exists), fall back to the first / only active one.
            // =================================================================
            $variant_warehouse_id = $request->input('variant_warehouse_id');

            if (!$variant_warehouse_id) {
                $warehouse_ids = Warehouse::where('is_active', true)->pluck('id');
                $variant_warehouse_id = $warehouse_ids->first();
            }

            foreach ($variant_ids as $i => $product_variant_id) {
                Product_Warehouse::create([
                    "product_id"   => $lims_product_data->id,
                    "variant_id"   => $product_variant_id,
                    "warehouse_id" => $variant_warehouse_id,
                    "qty"          => $variant_qties[$i] ?? 0,
                    "price"        => $lims_product_data->price,
                ]);
            }

            // =================================================================
            // Set the product's qty to the SUM of all variant qtys
            // =================================================================
            $lims_product_data->qty = $variant_total_qty;
            $lims_product_data->save();
        }
        // =====================================================================

        // INITIAL STOCK for non-variant products (unchanged from original)
        $initial_stock = 0;
        if (!isset($data['is_variant']) && isset($data['is_initial_stock']) && !isset($data['is_batch'])) {
            foreach (($data['stock_warehouse_id'] ?? []) as $key => $warehouse_id) {
                $stock = $data['stock'][$key] ?? 0;
                if ($stock > 0) {
                    $this->autoPurchase($lims_product_data, $warehouse_id, $stock);
                    $initial_stock += $stock;
                }
            }

            if ($initial_stock > 0) {
                $lims_product_data->qty += $initial_stock;
                $lims_product_data->save();
            }
        }

        if (isset($data['is_diffPrice'])) {
            foreach (($data['diff_price'] ?? []) as $key => $diff_price) {
                $warehouse_id = $data['warehouse_id'][$key] ?? null;
                if ($diff_price && $warehouse_id) {
                    Product_Warehouse::create([
                        "product_id"   => $lims_product_data->id,
                        "warehouse_id" => $warehouse_id,
                        "qty"          => 0,
                        "price"        => $diff_price
                    ]);
                }
            }
        } elseif (!isset($data['is_initial_stock']) && !isset($data['is_batch']) && config('without_stock') == 'yes') {
            $warehouse_ids = Warehouse::where('is_active', true)->pluck('id');
            foreach ($warehouse_ids as $warehouse_id) {
                if (!count($variant_ids)) {
                    Product_Warehouse::create([
                        "product_id"   => $lims_product_data->id,
                        "warehouse_id" => $warehouse_id,
                        "qty"          => 0,
                    ]);
                }
                // Variant products already have warehouse rows from the block above
            }
        }
        $this->cacheForget('product_list');
        $this->cacheForget('product_list_with_variant');
        return redirect()->route('products.index')->with('create_message', 'Product created successfully');
    }


    /**
     * ============================================================================
     * updateProduct()
     * ============================================================================
     */
    public function updateProduct(Request $request)
    {
        if (!env('USER_VERIFIED')) {
            return redirect()->back()->with('not_permitted', 'This feature is disable for demo!');
        } else {
            $this->validate($request, [
                'id' => ['required', 'integer', 'exists:products,id'],
                'type' => ['required', Rule::in(['standard', 'combo', 'digital', 'service'])],
                'name' => [
                    'required', 'string', 'max:255',
                    Rule::unique('products')->ignore($request->input('id'))->where(function ($query) {
                        return $query->where('is_active', 1);
                    }),
                ],
                'code' => [
                    'required', 'max:255',
                    Rule::unique('products')->ignore($request->input('id'))->where(function ($query) {
                        return $query->where('is_active', 1);
                    }),
                ]
            ]);

            $lims_product_data = Product::findOrFail($request->input('id'));

            // Build combinations BEFORE json_encode overwrites the raw arrays
            $variant_combinations = [];
            if ($request->boolean('is_variant')) {
                $variant_combinations = $this->buildVariantCombinations($request->input('variant_value', []));
            }

            $data = $request->except('image', 'file', 'prev_img');
            $data['product_barcode'] = $request->product_barcode;
            $data['box_barcode']     = $request->box_barcode;
            $data['name'] = htmlspecialchars(trim($data['name']));
            $data['slug'] = Str::slug($data['name'], '-');
            $data['slug'] = preg_replace('/[^A-Za-z0-9\-]/', '', $data['slug']);
            $data['slug'] = str_replace('\/', '/', $data['slug']);
            if ($data['type'] == 'combo') {
                $data['product_list'] = implode(",", $data['product_id'] ?? []);
                $data['variant_list'] = implode(",", $data['variant_id'] ?? []);
                $data['qty_list']     = implode(",", $data['product_qty'] ?? []);
                $data['price_list']   = implode(",", $data['unit_price'] ?? []);
                $data['cost'] = $data['unit_id'] = $data['purchase_unit_id'] = $data['sale_unit_id'] = 0;
            } elseif ($data['type'] == 'digital' || $data['type'] == 'service') {
                $data['cost'] = $data['unit_id'] = $data['purchase_unit_id'] = $data['sale_unit_id'] = 0;
            }

            if (!isset($data['featured']))         $data['featured']         = 0;
            if (!isset($data['is_embeded']))       $data['is_embeded']       = 0;
            if (!isset($data['promotion']))        $data['promotion']        = null;
            if (!isset($data['is_batch']))         $data['is_batch']         = null;
            if (!isset($data['is_imei']))          $data['is_imei']          = null;
            if (!isset($data['is_ecommerce']))     $data['is_ecommerce']     = false;
            if (!isset($data['is_featured']))      $data['is_featured']      = false;
            if (!isset($data['is_sync_disable']) && \Schema::hasColumn('products', 'is_sync_disable')) {
                $data['is_sync_disable'] = null;
            }

            $data['product_details'] = str_replace('"', '@', $data['product_details'] ?? '');
            $data['starting_date'] = $data['starting_date'] ?? null;
            $data['last_date'] = $data['last_date'] ?? null;
            if ($data['starting_date']) {
                $data['starting_date'] = date('Y-m-d', strtotime($data['starting_date']));
            }
            if ($data['last_date']) {
                $data['last_date'] = date('Y-m-d', strtotime($data['last_date']));
            }

            // Images
            $previous_images = [];
            if ($request->prev_img) {
                foreach ($request->prev_img as $key => $prev_img) {
                    if (!in_array($prev_img, $previous_images)) {
                        $previous_images[] = $prev_img;
                    }
                }
                $lims_product_data->image = implode(",", $previous_images);
                $lims_product_data->save();
            } else {
                $lims_product_data->image = null;
                $lims_product_data->save();
            }

            if ($request->image) {
                File::ensureDirectoryExists(public_path('images/product'));
                File::ensureDirectoryExists(public_path('images/product/large'));
                File::ensureDirectoryExists(public_path('images/product/medium'));
                File::ensureDirectoryExists(public_path('images/product/small'));
                $images = $request->image;
                $image_names = [];
                $length = count(explode(",", $lims_product_data->image));
                foreach ($images as $key => $image) {
                    $ext = pathinfo($image->getClientOriginalName(), PATHINFO_EXTENSION);
                    if (!config('database.connections.saleprosaas_landlord')) {
                        $imageName = date("Ymdhis") . ($length + $key + 1) . '.' . $ext;
                        $image->move('public/images/product', $imageName);
                        $img_lg = Image::make('public/images/product/' . $imageName)->fit(500, 500)->save('public/images/product/large/' . $imageName, 90);
                        $img_md = Image::make('public/images/product/' . $imageName)->fit(250, 250)->save('public/images/product/medium/' . $imageName, 100);
                        $img_sm = Image::make('public/images/product/' . $imageName)->fit(100, 100)->save('public/images/product/small/' . $imageName, 100);
                    } else {
                        $imageName = $this->getTenantId() . '_' . date("Ymdhis") . ($length + $key + 1) . '.' . $ext;
                        $image->move('public/images/product', $imageName);
                        $img_lg = Image::make('public/images/product/' . $imageName)->fit(500, 500)->save('public/images/product/large/' . $imageName, 90);
                        $img_md = Image::make('public/images/product/' . $imageName)->fit(250, 250)->save('public/images/product/medium/' . $imageName, 100);
                        $img_sm = Image::make('public/images/product/' . $imageName)->fit(100, 100)->save('public/images/product/small/' . $imageName, 100);
                    }
                    $image_names[] = $imageName;
                }
                if ($lims_product_data->image) {
                    $data['image'] = $lims_product_data->image . ',' . implode(",", $image_names);
                } else {
                    $data['image'] = implode(",", $image_names);
                }
            } else {
                $data['image'] = $lims_product_data->image;
            }

            $file = $request->file;
            if ($file) {
                File::ensureDirectoryExists(public_path('product/files'));
                $ext = pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION);
                $fileName = time() . '_' . uniqid() . ($ext ? '.' . $ext : '');
                $file->move(public_path('product/files'), $fileName);
                $data['file'] = $fileName;
            }

            $old_product_variant_ids = ProductVariant::where('product_id', $request->input('id'))->pluck('id')->toArray();
            $new_product_variant_ids = [];

            // =====================================================================
            // ✅ Resolve the chosen warehouse for variant stock.
            //    Form sends variant_warehouse_id; fallback to the first / only
            //    active warehouse if missing.
            // =====================================================================
            $variant_warehouse_id = $request->input('variant_warehouse_id');
            if (!$variant_warehouse_id) {
                $warehouse_ids = Warehouse::where('is_active', true)->pluck('id');
                $variant_warehouse_id = $warehouse_ids->first();
            }

            // =====================================================================
            // VARIANT SYNC — match combinations by their name ("White/S")
            // =====================================================================
            if (isset($data['is_variant'])) {
                if (isset($data['variant_option']) && isset($data['variant_value'])) {
                    $data['variant_option'] = json_encode($data['variant_option']);
                    $data['variant_value']  = json_encode($data['variant_value']);
                }

                // variant_type ids so new values get the right variant_type_id
                $variant_type_ids = [];
                if (!empty($request->input('variant_option'))) {
                    $typeRows = DB::table('variant_types')
                        ->whereIn('name', (array)$request->input('variant_option'))
                        ->pluck('id', 'name');
                    foreach ((array)$request->input('variant_option') as $i => $optName) {
                        $variant_type_ids[$i] = $typeRows[$optName] ?? null;
                    }
                }

                foreach ($variant_combinations as $key => $combo) {
                    $variant_name = implode('/', $combo);

                    // variants table holds VALUES only -> ensure the value exists
                    $lims_variant_data = Variant::where('name', $combo[0])->first();
                    if (!$lims_variant_data) {
                        $lims_variant_data = new Variant;
                        $lims_variant_data->name = $combo[0];
                        if (!empty($variant_type_ids[0])) {
                            $lims_variant_data->variant_type_id = $variant_type_ids[0];
                        }
                        $lims_variant_data->save();
                    }

                    $lims_product_variant_data = ProductVariant::where([
                        ['product_id', $lims_product_data->id],
                        ['name', $variant_name]
                    ])->first();

                    if ($lims_product_variant_data) {
                        // Existing combination — update its qty from the form
                        $new_qty = isset($data['variant_qty'][$key]) ? (float)$data['variant_qty'][$key] : $lims_product_variant_data->qty;
                        $lims_product_variant_data->update([
                            'variant_id'       => $lims_variant_data->id,
                            'position'         => $key + 1,
                            'item_code'        => $data['item_code'][$key] ?? ($variant_name . '-' . $data['code']),
                            'additional_cost'  => $data['additional_cost'][$key] ?? 0,
                            'additional_price' => $data['additional_price'][$key] ?? 0,
                            'qty'              => $new_qty,
                        ]);

                        // ✅ Update warehouse stock ONLY for the selected warehouse
                        $pw = Product_Warehouse::where([
                            ['product_id',   $lims_product_data->id],
                            ['variant_id',   $lims_product_variant_data->id],
                            ['warehouse_id', $variant_warehouse_id],
                        ])->first();

                        if ($pw) {
                            $pw->qty = $new_qty;
                            $pw->save();
                        } else {
                            Product_Warehouse::create([
                                'product_id'   => $lims_product_data->id,
                                'variant_id'   => $lims_product_variant_data->id,
                                'warehouse_id' => $variant_warehouse_id,
                                'qty'          => $new_qty,
                                'price'        => null
                            ]);
                        }
                    } else {
                        // New combination
                        $lims_product_variant_data = new ProductVariant();
                        $lims_product_variant_data->product_id        = $lims_product_data->id;
                        $lims_product_variant_data->variant_id         = $lims_variant_data->id;
                        $lims_product_variant_data->position           = $key + 1;
                        $lims_product_variant_data->name               = $variant_name;
                        $form_item_code = $data['item_code'][$key] ?? '';
                       if (!$form_item_code || substr($form_item_code, -1) === '-') {
                           // JS sent an empty or broken suffix → rebuild from variant_name + product code
                           $lims_product_variant_data->item_code = $variant_name . '-' . $data['code'];
                       } else {
                           $lims_product_variant_data->item_code = $form_item_code;
                       }
                        //$lims_product_variant_data->item_code          = $data['item_code'][$key] ?? ($variant_name . '-' . $data['code']);
                        $lims_product_variant_data->additional_cost    = $data['additional_cost'][$key] ?? 0;
                        $lims_product_variant_data->additional_price   = $data['additional_price'][$key] ?? 0;
                        $lims_product_variant_data->qty                = isset($data['variant_qty'][$key]) ? (float)$data['variant_qty'][$key] : 0;
                        $lims_product_variant_data->save();

                        // ✅ Create warehouse row ONLY for the selected warehouse
                        Product_Warehouse::create([
                            'product_id'   => $lims_product_data->id,
                            'variant_id'   => $lims_product_variant_data->id,
                            'warehouse_id' => $variant_warehouse_id,
                            'qty'          => $lims_product_variant_data->qty,
                            'price'        => null
                        ]);
                    }
                    $new_product_variant_ids[] = $lims_product_variant_data->id;
                }

                // =================================================================
                // ✅ CLEANUP: Delete warehouse rows for variants in OTHER warehouses.
                //    Stock physically "moves" to the selected warehouse instead of
                //    being duplicated across every warehouse.
                // =================================================================
                Product_Warehouse::where('product_id', $lims_product_data->id)
                    ->whereNotNull('variant_id')
                    ->where('warehouse_id', '!=', $variant_warehouse_id)
                    ->delete();
            } else {
                $data['is_variant']      = null;
                $data['variant_option']  = null;
                $data['variant_value']   = null;
            }

            // Delete old product variants (and their warehouse rows) that no longer exist
            foreach ($old_product_variant_ids as $key => $product_variant_id) {
                if (!in_array($product_variant_id, $new_product_variant_ids)) {
                    Product_Warehouse::where('product_id', $lims_product_data->id)
                        ->where('variant_id', $product_variant_id)
                        ->delete();
                    ProductVariant::whereKey($product_variant_id)->delete();
                }
            }
            // =====================================================================

            if (isset($data['is_diffPrice'])) {
                foreach (($data['diff_price'] ?? []) as $key => $diff_price) {
                    $warehouse_id = $data['warehouse_id'][$key] ?? null;
                    if ($diff_price && $warehouse_id) {
                        $lims_product_warehouse_data = Product_Warehouse::FindProductWithoutVariant($lims_product_data->id, $warehouse_id)->first();
                        if ($lims_product_warehouse_data) {
                            $lims_product_warehouse_data->price = $diff_price;
                            $lims_product_warehouse_data->save();
                        } else {
                            Product_Warehouse::create([
                                "product_id"   => $lims_product_data->id,
                                "warehouse_id" => $warehouse_id,
                                "qty"          => 0,
                                "price"        => $diff_price
                            ]);
                        }
                    }
                }
            } else {
                $data['is_diffPrice'] = false;
                foreach (($data['warehouse_id'] ?? []) as $key => $warehouse_id) {
                    $lims_product_warehouse_data = Product_Warehouse::FindProductWithoutVariant($lims_product_data->id, $warehouse_id)->first();
                    if ($lims_product_warehouse_data) {
                        $lims_product_warehouse_data->price = null;
                        $lims_product_warehouse_data->save();
                    }
                }
            }
            $lims_product_data->update($data);

            // =====================================================================
            // For variant products, set the product's qty to the SUM of all
            // variant combination qtys.
            // =====================================================================
            if (isset($data['is_variant'])) {
                $lims_product_data->qty = ProductVariant::where('product_id', $lims_product_data->id)->sum('qty');
                $lims_product_data->save();
            }

            // UPDATE INITIAL STOCK (non-variant products only)
            if (isset($data['is_initial_stock']) && $data['is_initial_stock'] == 1 && !isset($data['is_variant'])) {
                $initial_stock_total = 0;

                $warehouse_ids = $request->stock_warehouse_id ?? [];
                $stock_values   = $request->stock ?? [];

                foreach ($warehouse_ids as $key => $warehouse_id) {
                    $stock_qty = (float)($stock_values[$key] ?? 0);
                    if ($stock_qty > 0) {
                        $pw = Product_Warehouse::firstOrCreate(
                            [
                                'product_id'   => $lims_product_data->id,
                                'warehouse_id' => $warehouse_id
                            ],
                            [
                                'qty' => 0,
                                'price' => null
                            ]
                        );
                        $pw->qty += $stock_qty;
                        $pw->save();
                        $initial_stock_total += $stock_qty;
                    }
                }
                info($initial_stock_total);
                if ($initial_stock_total > 0) {
                    $lims_product_data->qty += $initial_stock_total;
                    $lims_product_data->save();
                }
            }

            if ($request->has('tax_id')) {
                if (is_array($request->tax_id)) {
                    $lims_product_data->product_taxes()->sync($request->tax_id);
                } else {
                    $lims_product_data->product_taxes()->sync([$request->tax_id]);
                }
            } else {
                $lims_product_data->product_taxes()->detach();
            }

            // Custom fields
            $custom_field_data = [];
            $custom_fields = CustomField::where('belongs_to', 'product')->select('name', 'type')->get();
            foreach ($custom_fields as $type => $custom_field) {
                $field_name = str_replace(' ', '_', strtolower($custom_field->name));
                if (isset($data[$field_name])) {
                    if ($custom_field->type == 'checkbox' || $custom_field->type == 'multi_select') {
                        $custom_field_data[$field_name] = implode(",", $data[$field_name]);
                    } else {
                        $custom_field_data[$field_name] = $data[$field_name];
                    }
                }
            }
            if (count($custom_field_data)) {
                DB::table('products')->where('id', $lims_product_data->id)->update($custom_field_data);
            }
            $this->cacheForget('product_list');
            $this->cacheForget('product_list_with_variant');
            return redirect()->route('products.index')->with('edit_message', 'Product updated successfully');
        }
    }



    /**
     * Turn the submitted variant_value[] strings ("White,Black", "S,M,L")
     * into the cartesian combination matrix:
     * [["White","S"],["White","M"],...] — same order the JS table builds.
     */
    private function buildVariantCombinations($variant_values)
    {
        $combinations = [[]];
        foreach ((array)$variant_values as $values_string) {
            $values = array_values(array_filter(array_map('trim', explode(',', (string)$values_string)), function($v) {
                return $v !== '';
            }));
            if (empty($values)) continue;

            $next = [];
            foreach ($combinations as $combo) {
                foreach ($values as $value) {
                    $next[] = array_merge($combo, [$value]);
                }
            }
            $combinations = $next;
        }
        return count($combinations[0]) ? $combinations : [];
    }




    public function autoPurchase($product_data, $warehouse_id, $stock)
    {
        $data['reference_no'] = 'pr-' . date("Ymd") . '-' . date("his");
        $data['user_id'] = Auth::id();
        $data['warehouse_id'] = $warehouse_id;
        $data['item'] = 1;
        $data['total_qty'] = $stock;
        $data['total_discount'] = 0;
        $data['status'] = 1;
        $data['payment_status'] = 2;

        // 🟩 Handle multi-taxes
        $taxes = $product_data->product_taxes; // Collection from pivot
        $total_tax_rate = 0;
        $total_tax = 0.00;
        $cost = 0.00;
        $net_unit_cost = 0.00;

        if ($taxes && $taxes->count() > 0) {
            foreach ($taxes as $tax_item) {
                $total_tax_rate += $tax_item->rate; // Add up all tax rates
            }

            if ($product_data->tax_method == 1) {
                // Exclusive: tax added on top
                $net_unit_cost = number_format($product_data->cost, 2, '.', '');
                $total_tax = number_format($product_data->cost * $stock * ($total_tax_rate / 100), 2, '.', '');
                $cost = number_format(($product_data->cost * $stock) + $total_tax, 2, '.', '');
            } else {
                // Inclusive: cost already includes tax
                $net_unit_cost = number_format((100 / (100 + $total_tax_rate)) * $product_data->cost, 2, '.', '');
                $total_tax = number_format(($product_data->cost - $net_unit_cost) * $stock, 2, '.', '');
                $cost = number_format($product_data->cost * $stock, 2, '.', '');
            }

            $tax_rate = $total_tax_rate;
            $data['total_tax'] = $total_tax;
            $data['total_cost'] = $cost;
        } else {
            // 🟩 No tax case
            $data['total_tax'] = 0.00;
            $data['total_cost'] = number_format($product_data->cost * $stock, 2, '.', '');
            $net_unit_cost = number_format($product_data->cost, 2, '.', '');
            $tax_rate = 0.00;
            $total_tax = 0.00;
            $cost = number_format($product_data->cost * $stock, 2, '.', '');
        }

        // 🟩 Update or create warehouse stock
        $product_warehouse_data = Product_Warehouse::select('id', 'qty')
            ->where([
                ['product_id', $product_data->id],
                ['warehouse_id', $warehouse_id]
            ])->first();

        if ($product_warehouse_data) {
            $product_warehouse_data->qty += $stock;
            $product_warehouse_data->save();
        } else {
            $lims_product_warehouse_data = new Product_Warehouse();
            $lims_product_warehouse_data->product_id = $product_data->id;
            $lims_product_warehouse_data->warehouse_id = $warehouse_id;
            $lims_product_warehouse_data->qty = $stock;
            $lims_product_warehouse_data->save();
        }

        // 🟩 Purchase summary
        $data['order_tax'] = 0;
        $data['grand_total'] = $data['total_cost'];
        $data['paid_amount'] = $data['grand_total'];

        // 🟩 Insert into purchase table
        $purchase_data = Purchase::create($data);

        // 🟩 Insert into product_purchases
        ProductPurchase::create([
            'purchase_id' => $purchase_data->id,
            'product_id' => $product_data->id,
            'qty' => $stock,
            'recieved' => $stock,
            'purchase_unit_id' => $product_data->unit_id,
            'net_unit_cost' => $net_unit_cost,
            'discount' => 0,
            'tax_rate' => $tax_rate,
            'tax' => $total_tax,
            'total' => $cost
        ]);

        // 🟩 Create payment record
        Payment::create([
            'payment_reference' => 'ppr-' . date("Ymd") . '-' . date("his"),
            'user_id' => Auth::id(),
            'purchase_id' => $purchase_data->id,
            'account_id' => 0,
            'amount' => $data['grand_total'],
            'change' => 0,
            'paying_method' => 'Cash'
        ]);
    }


 public function history(Request $request)
{
    if(Auth::user()->hasPermissionTo('product_history')) {
        if($request->input('warehouse_id'))
            $warehouse_id = $request->input('warehouse_id');
        else
            $warehouse_id = 0;

        // ✅ Default each date independently to avoid NULL ending_date
        $starting_date = $request->filled('starting_date')
            ? $request->input('starting_date')
            : date("Y-m-d", strtotime('-1 year'));

        $ending_date = $request->filled('ending_date')
            ? $request->input('ending_date')
            : date("Y-m-d");

        $product_id = $request->input('product_id');
        $product_data = Product::select('name', 'code')->find($product_id);
        $lims_warehouse_list = Warehouse::where('is_active', true)->get();
        return view('backend.product.history',compact('starting_date', 'ending_date', 'warehouse_id', 'product_id', 'product_data', 'lims_warehouse_list'));
    }
    else
        return redirect()->back()->with('not_permitted', 'Sorry! You are not allowed to access this module');
}

    public function saleHistoryData(Request $request)
    {
        $columns = array(
            1 => 'created_at',
            2 => 'reference_no',
        );

        $product_id = $request->input('product_id');
        $warehouse_id = $request->input('warehouse_id');

            // ✅ Null-safe dates with sensible defaults
        $starting_date = $request->filled('starting_date')
            ? $request->input('starting_date')
            : date("Y-m-d", strtotime('-1 year'));
        $ending_date   = $request->filled('ending_date')
            ? $request->input('ending_date')
            : date("Y-m-d");

        $q = DB::table('sales')
            ->join('product_sales', 'sales.id', '=', 'product_sales.sale_id')
            ->where('product_sales.product_id', $product_id)
            ->whereDate('sales.created_at', '>=', $starting_date)
            ->whereDate('sales.created_at', '<=', $ending_date);


        if($warehouse_id)
            $q = $q->where('warehouse_id', $warehouse_id);
        if($this->isStaff() && config('staff_access') == 'own')
            $q = $q->where('sales.user_id', Auth::id());

        $totalData = $q->count();
        $totalFiltered = $totalData;

        if($request->input('length') != -1)
            $limit = $request->input('length');
        else
            $limit = $totalData;
        $start = $request->input('start');
        $order = 'sales.'.$columns[$request->input('order.0.column')];
        $dir = $request->input('order.0.dir');
        $q = $q->join('customers', 'sales.customer_id', '=', 'customers.id')
                ->join('warehouses', 'sales.warehouse_id', '=', 'warehouses.id')
                ->select('sales.id', 'sales.reference_no', 'sales.created_at', 'customers.name as customer_name', 'customers.phone_number as customer_number', 'warehouses.name as warehouse_name', 'product_sales.qty', 'product_sales.sale_unit_id', 'product_sales.total')
                ->offset($start)
                ->limit($limit)
                ->orderBy($order, $dir);
        if(empty($request->input('search.value'))) {
            $sales = $q->get();
        }
        else
        {
            $search = $request->input('search.value');
            $q = $q->whereDate('sales.created_at', '=' , date('Y-m-d', strtotime(str_replace('/', '-', $search))));
            if($this->isStaff() && config('staff_access') == 'own') {
                $sales =  $q->orwhere([
                                ['sales.reference_no', 'LIKE', "%{$search}%"],
                                ['sales.user_id', Auth::id()]
                            ])
                            ->get();
                $totalFiltered = $q->orwhere([
                                    ['sales.reference_no', 'LIKE', "%{$search}%"],
                                    ['sales.user_id', Auth::id()]
                                ])
                                ->count();
            }
            else {
                $sales =  $q->orwhere('sales.reference_no', 'LIKE', "%{$search}%")->get();
                $totalFiltered = $q->orwhere('sales.reference_no', 'LIKE', "%{$search}%")->count();
            }
        }
        $data = array();
        if(!empty($sales))
        {
            foreach ($sales as $key => $sale)
            {
                $nestedData['id'] = $sale->id;
                $nestedData['key'] = $key;
                $nestedData['date'] = date(config('date_format'), strtotime($sale->created_at));
                $nestedData['reference_no'] = $sale->reference_no;
                $nestedData['warehouse'] = $sale->warehouse_name;
                $nestedData['customer'] = $sale->customer_name.' ['.($sale->customer_number).']';
                $qty = (int) $sale->qty;

                $nestedData['qty'] = $qty;

                if ($sale->sale_unit_id) {
                    $unit_data = DB::table('units')->select('unit_name')->find($sale->sale_unit_id);
                    $nestedData['qty'] .= ' ' . $unit_data->unit_name;
                     $nestedData['unit_name'] = $unit_data->unit_name;
                }

                $nestedData['unit_price'] = number_format(($sale->total / $sale->qty), config('decimal'));
                $nestedData['sub_total'] = number_format($sale->total, config('decimal'));
                $data[] = $nestedData;
            }
        }
        $json_data = array(
            "draw"            => intval($request->input('draw')),
            "recordsTotal"    => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data"            => $data
        );
        echo json_encode($json_data);
    }

    public function purchaseHistoryData(Request $request)
    {
        $columns = array(
            1 => 'created_at',
            2 => 'reference_no',
        );

        $product_id = $request->input('product_id');
        $warehouse_id = $request->input('warehouse_id');

        $starting_date = $request->filled('starting_date')
            ? $request->input('starting_date')
            : date("Y-m-d", strtotime('-1 year'));
        $ending_date   = $request->filled('ending_date')
            ? $request->input('ending_date')
            : date("Y-m-d");

        $q = DB::table('purchases')
            ->join('product_purchases', 'purchases.id', '=', 'product_purchases.purchase_id')
            ->where('product_purchases.product_id', $product_id)
            ->whereDate('purchases.created_at', '>=', $starting_date)
            ->whereDate('purchases.created_at', '<=', $ending_date);
        if($warehouse_id)
            $q = $q->where('warehouse_id', $warehouse_id);
        if($this->isStaff() && config('staff_access') == 'own')
            $q = $q->where('purchases.user_id', Auth::id());

        $totalData = $q->count();
        $totalFiltered = $totalData;

        if($request->input('length') != -1)
            $limit = $request->input('length');
        else
            $limit = $totalData;
        $start = $request->input('start');
        $order = 'purchases.'.$columns[$request->input('order.0.column')];
        $dir = $request->input('order.0.dir');
        $q = $q->leftJoin('suppliers', 'purchases.supplier_id', '=', 'suppliers.id')
                ->join('warehouses', 'purchases.warehouse_id', '=', 'warehouses.id')
                ->offset($start)
                ->limit($limit)
                ->orderBy($order, $dir);
        if(empty($request->input('search.value'))) {
            $purchases = $q->select('purchases.id', 'purchases.reference_no', 'purchases.created_at', 'purchases.supplier_id', 'suppliers.name as supplier_name', 'suppliers.phone_number as supplier_number', 'warehouses.name as warehouse_name', 'product_purchases.qty', 'product_purchases.purchase_unit_id', 'product_purchases.total')->get();
        }
        else
        {
            $search = $request->input('search.value');
            $q = $q->whereDate('purchases.created_at', '=' , date('Y-m-d', strtotime(str_replace('/', '-', $search))));
            if($this->isStaff() && config('staff_access') == 'own') {
                $purchases =  $q->select('purchases.id', 'purchases.reference_no', 'purchases.created_at', 'purchases.supplier_id', 'suppliers.name as supplier_name', 'suppliers.phone_number as supplier_number', 'warehouses.name as warehouse_name', 'product_purchases.qty', 'product_purchases.purchase_unit_id', 'product_purchases.total')
                            ->orwhere([
                                ['purchases.reference_no', 'LIKE', "%{$search}%"],
                                ['purchases.user_id', Auth::id()]
                            ])->get();
                $totalFiltered = $q->orwhere([
                                    ['purchases.reference_no', 'LIKE', "%{$search}%"],
                                    ['purchases.user_id', Auth::id()]
                                ])->count();
            }
            else {
                $purchases =  $q->select('purchases.id', 'purchases.reference_no', 'purchases.created_at', 'purchases.supplier_id', 'suppliers.name as supplier_name', 'suppliers.phone_number as supplier_number', 'warehouses.name as warehouse_name', 'product_purchases.qty', 'product_purchases.purchase_unit_id', 'product_purchases.total')
                            ->orwhere('purchases.reference_no', 'LIKE', "%{$search}%")
                            ->get();
                $totalFiltered = $q->orwhere('purchases.reference_no', 'LIKE', "%{$search}%")->count();
            }
        }
        $data = array();
        if(!empty($purchases))
        {
            foreach ($purchases as $key => $purchase)
            {
                $nestedData['id'] = $purchase->id;
                $nestedData['key'] = $key;
                $nestedData['date'] = date(config('date_format'), strtotime($purchase->created_at));
                $nestedData['reference_no'] = $purchase->reference_no;
                $nestedData['warehouse'] = $purchase->warehouse_name;
                if($purchase->supplier_id)
                    $nestedData['supplier'] = $purchase->supplier_name.' ['.($purchase->supplier_number).']';
                else
                    $nestedData['supplier'] = 'N/A';
                // $nestedData['qty'] = number_format($purchase->qty, config('decimal'));
                // if($purchase->purchase_unit_id) {
                //     $unit_data = DB::table('units')->select('unit_code')->find($purchase->purchase_unit_id);
                //     $nestedData['qty'] .= ' '.$unit_data->unit_code;
                // }
                $qty = (int) $purchase->qty;

                    $nestedData['qty'] = $qty;

                    if ($purchase->purchase_unit_id) {
                        $unit_data = DB::table('units')->select('unit_name')->find($purchase->purchase_unit_id);
                        $nestedData['qty'] .= ' ' . $unit_data->unit_name;
                        $nestedData['unit_name'] = $unit_data->unit_name;

                    }

                $nestedData['unit_cost'] = number_format(($purchase->total / $purchase->qty), config('decimal'));
                $nestedData['sub_total'] = number_format($purchase->total, config('decimal'));
                $data[] = $nestedData;
            }
        }
        $json_data = array(
            "draw"            => intval($request->input('draw')),
            "recordsTotal"    => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data"            => $data
        );
        echo json_encode($json_data);
    }

    public function saleReturnHistoryData(Request $request)
    {
        $columns = array(
            1 => 'created_at',
            2 => 'reference_no',
        );

        $product_id = $request->input('product_id');
        $warehouse_id = $request->input('warehouse_id');

        $starting_date = $request->filled('starting_date')
            ? $request->input('starting_date')
            : date("Y-m-d", strtotime('-1 year'));
        $ending_date   = $request->filled('ending_date')
            ? $request->input('ending_date')
            : date("Y-m-d");

        $q = DB::table('returns')
            ->join('product_returns', 'returns.id', '=', 'product_returns.return_id')
            ->where('product_returns.product_id', $product_id)
            ->whereDate('returns.created_at', '>=', $starting_date)
            ->whereDate('returns.created_at', '<=', $ending_date);
        if($warehouse_id)
            $q = $q->where('warehouse_id', $warehouse_id);
        if($this->isStaff() && config('staff_access') == 'own')
            $q = $q->where('returns.user_id', Auth::id());

        $totalData = $q->count();
        $totalFiltered = $totalData;

        if($request->input('length') != -1)
            $limit = $request->input('length');
        else
            $limit = $totalData;
        $start = $request->input('start');
        $order = 'returns.'.$columns[$request->input('order.0.column')];
        $dir = $request->input('order.0.dir');
        $q = $q->join('customers', 'returns.customer_id', '=', 'customers.id')
                ->join('warehouses', 'returns.warehouse_id', '=', 'warehouses.id')
                ->offset($start)
                ->limit($limit)
                ->orderBy($order, $dir);
        if(empty($request->input('search.value'))) {
            $returnss = $q->select('returns.id', 'returns.reference_no', 'returns.created_at', 'customers.name as customer_name', 'customers.phone_number as customer_number', 'warehouses.name as warehouse_name', 'product_returns.qty', 'product_returns.sale_unit_id', 'product_returns.total')->get();
        }
        else
        {
            $search = $request->input('search.value');
            $q = $q->whereDate('returns.created_at', '=' , date('Y-m-d', strtotime(str_replace('/', '-', $search))));
            if($this->isStaff() && config('staff_access') == 'own') {
                $returnss =  $q->select('returns.id', 'returns.reference_no', 'returns.created_at', 'customers.name as customer_name', 'customers.phone_number as customer_number', 'warehouses.name as warehouse_name', 'product_returns.qty', 'product_returns.sale_unit_id', 'product_returns.total')
                            ->orwhere([
                                ['returns.reference_no', 'LIKE', "%{$search}%"],
                                ['returns.user_id', Auth::id()]
                            ])
                            ->get();
                $totalFiltered = $q->orwhere([
                                    ['returns.reference_no', 'LIKE', "%{$search}%"],
                                    ['returns.user_id', Auth::id()]
                                ])
                                ->count();
            }
            else {
                $returnss =  $q->select('returns.id', 'returns.reference_no', 'returns.created_at', 'customers.name as customer_name', 'customers.phone_number as customer_number', 'warehouses.name as warehouse_name', 'product_returns.qty', 'product_returns.sale_unit_id', 'product_returns.total')
                            ->orwhere('returns.reference_no', 'LIKE', "%{$search}%")
                            ->get();
                $totalFiltered = $q->orwhere('returns.reference_no', 'LIKE', "%{$search}%")->count();
            }
        }
        $data = array();
        if(!empty($returnss))
        {
            foreach ($returnss as $key => $returns)
            {
                $nestedData['id'] = $returns->id;
                $nestedData['key'] = $key;
                $nestedData['date'] = date(config('date_format'), strtotime($returns->created_at));
                $nestedData['reference_no'] = $returns->reference_no;
                $nestedData['warehouse'] = $returns->warehouse_name;
                $nestedData['customer'] = $returns->customer_name.' ['.($returns->customer_number).']';
                $nestedData['qty'] = number_format($returns->qty, config('decimal'));
                if($returns->sale_unit_id) {
                    $unit_data = DB::table('units')->select('unit_code')->find($returns->sale_unit_id);
                    $nestedData['qty'] .= ' '.$unit_data->unit_code;
                }
                $nestedData['unit_price'] = number_format(($returns->total / $returns->qty), config('decimal'));
                $nestedData['sub_total'] = number_format($returns->total, config('decimal'));
                $data[] = $nestedData;
            }
        }
        $json_data = array(
            "draw"            => intval($request->input('draw')),
            "recordsTotal"    => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data"            => $data
        );
        echo json_encode($json_data);
    }

    public function purchaseReturnHistoryData(Request $request)
    {
        $columns = array(
            1 => 'created_at',
            2 => 'reference_no',
        );

        $product_id = $request->input('product_id');
        $warehouse_id = $request->input('warehouse_id');


        $starting_date = $request->filled('starting_date')
            ? $request->input('starting_date')
            : date("Y-m-d", strtotime('-1 year'));
        $ending_date   = $request->filled('ending_date')
            ? $request->input('ending_date')
            : date("Y-m-d");

        $q = DB::table('return_purchases')
            ->join('purchase_product_return', 'return_purchases.id', '=', 'purchase_product_return.return_id')
            ->where('purchase_product_return.product_id', $product_id)
            ->whereDate('return_purchases.created_at', '>=', $starting_date)
            ->whereDate('return_purchases.created_at', '<=', $ending_date);
        if($warehouse_id)
            $q = $q->where('warehouse_id', $warehouse_id);
        if($this->isStaff() && config('staff_access') == 'own')
            $q = $q->where('return_purchases.user_id', Auth::id());

        $totalData = $q->count();
        $totalFiltered = $totalData;

        if($request->input('length') != -1)
            $limit = $request->input('length');
        else
            $limit = $totalData;
        $start = $request->input('start');
        $order = 'return_purchases.'.$columns[$request->input('order.0.column')];
        $dir = $request->input('order.0.dir');
        $q = $q->leftJoin('suppliers', 'return_purchases.supplier_id', '=', 'suppliers.id')
                ->join('warehouses', 'return_purchases.warehouse_id', '=', 'warehouses.id')
                ->select('return_purchases.id', 'return_purchases.reference_no', 'return_purchases.created_at', 'return_purchases.supplier_id', 'suppliers.name as supplier_name', 'suppliers.phone_number as supplier_number', 'warehouses.name as warehouse_name', 'purchase_product_return.qty', 'purchase_product_return.purchase_unit_id', 'purchase_product_return.total')
                ->offset($start)
                ->limit($limit)
                ->orderBy($order, $dir);
        if(empty($request->input('search.value'))) {
            $return_purchases = $q->get();
        }
        else
        {
            $search = $request->input('search.value');
            $q = $q->whereDate('return_purchases.created_at', '=' , date('Y-m-d', strtotime(str_replace('/', '-', $search))));

            if($this->isStaff() && config('staff_access') == 'own') {
                $return_purchases =  $q->orwhere([
                                        ['return_purchases.reference_no', 'LIKE', "%{$search}%"],
                                        ['return_purchases.user_id', Auth::id()]
                                    ])
                                    ->get();
                $totalFiltered = $q->orwhere([
                                    ['return_purchases.reference_no', 'LIKE', "%{$search}%"],
                                    ['return_purchases.user_id', Auth::id()]
                                ])
                                ->count();
            }
            else {
                $return_purchases =  $q->orwhere('return_purchases.reference_no', 'LIKE', "%{$search}%")->get();
                $totalFiltered = $q->orwhere('return_purchases.reference_no', 'LIKE', "%{$search}%")->count();
            }
        }
        $data = array();
        if(!empty($return_purchases))
        {
            foreach ($return_purchases as $key => $return_purchase)
            {
                $nestedData['id'] = $return_purchase->id;
                $nestedData['key'] = $key;
                $nestedData['date'] = date(config('date_format'), strtotime($return_purchase->created_at));
                $nestedData['reference_no'] = $return_purchase->reference_no;
                $nestedData['warehouse'] = $return_purchase->warehouse_name;
                if($return_purchase->supplier_id)
                    $nestedData['supplier'] = $return_purchase->supplier_name.' ['.($return_purchase->supplier_number).']';
                else
                    $nestedData['supplier'] = 'N/A';
                $nestedData['qty'] = number_format($return_purchase->qty, config('decimal'));
                if($return_purchase->purchase_unit_id) {
                    $unit_data = DB::table('units')->select('unit_code')->find($return_purchase->purchase_unit_id);
                    $nestedData['qty'] .= ' '.$unit_data->unit_code;
                }
                $nestedData['unit_cost'] = number_format(($return_purchase->total / $return_purchase->qty), config('decimal'));
                $nestedData['sub_total'] = number_format($return_purchase->total, config('decimal'));
                $data[] = $nestedData;
            }
        }
        $json_data = array(
            "draw"            => intval($request->input('draw')),
            "recordsTotal"    => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data"            => $data
        );
        echo json_encode($json_data);
    }

    public function variantData($id)
    {
        if($this->isStaff()) {
            return ProductVariant::join('variants', 'product_variants.variant_id', '=', 'variants.id')
                ->join('product_warehouse', function($join) {
                    $join->on('product_variants.product_id', '=', 'product_warehouse.product_id');
                    $join->on('product_variants.variant_id', '=', 'product_warehouse.variant_id');
                })
                ->select('variants.name', 'product_variants.item_code', 'product_variants.additional_cost', 'product_variants.additional_price', 'product_warehouse.qty')
                ->where([
                    ['product_warehouse.product_id', $id],
                    ['product_warehouse.warehouse_id', Auth::user()->warehouse_id]
                ])
                ->orderBy('product_variants.position')
                ->get();
        }
        else {
            return ProductVariant::join('variants', 'product_variants.variant_id', '=', 'variants.id')
                ->select('variants.name', 'product_variants.item_code', 'product_variants.additional_cost', 'product_variants.additional_price', 'product_variants.qty')
                ->orderBy('product_variants.position')
                ->where('product_id', $id)
                ->get();
        }
    }

    // public function edit($id)
    // {
    //     if (Auth::user()->hasPermissionTo('products-edit')) {
    //         $lims_product_list_without_variant = $this->productWithoutVariant();
    //         $lims_product_list_with_variant = $this->productWithVariant();
    //         $lims_brand_list = Brand::where('is_active', true)->get();
    //         $lims_category_list = Category::where('is_active', true)->get();
    //         $lims_unit_list = Unit::where('is_active', true)->get();
    //         $lims_tax_list = Tax::where('is_active', true)->get();
    //         $lims_product_data = Product::where('id', $id)->first();

    //         $cost  = (float) $lims_product_data->cost;
    //         $price = (float) $lims_product_data->price;
    //         $margin = (float) $lims_product_data->profit_margin;
    //         if ($cost > 0 && $price > 0) {
    //             $calculatedMargin = (($price - $cost) / $cost) * 100;

    //             if (round($calculatedMargin, 2) != round($margin, 2)) {
    //                 $lims_product_data->profit_margin = round($calculatedMargin, 2);
    //             }
    //         }

    //         if($lims_product_data->variant_option) {
    //             $lims_product_data->variant_option = json_decode($lims_product_data->variant_option);
    //             $lims_product_data->variant_value = json_decode($lims_product_data->variant_value);
    //         }
    //         $lims_product_variant_data = $lims_product_data->variant()->orderBy('position')->get();
    //         $lims_warehouse_list = Warehouse::where('is_active', true)->get();
    //         $noOfVariantValue = 0;
    //         $custom_fields = CustomField::where('belongs_to', 'product')->get();
    //         return view('backend.product.edit',compact('lims_product_list_without_variant', 'lims_product_list_with_variant', 'lims_brand_list', 'lims_category_list', 'lims_unit_list', 'lims_tax_list', 'lims_product_data', 'lims_product_variant_data', 'lims_warehouse_list', 'noOfVariantValue', 'custom_fields'));
    //     }
    //     else
    //         return redirect()->back()->with('not_permitted', 'Sorry! You are not allowed to access this module');
    // }



    // public function updateProduct(Request $request)
    // {
    //     info($request->all());
    //     if(!env('USER_VERIFIED')) {
    //         return redirect()->back()->with('not_permitted', 'This feature is disable for demo!');
    //     }
    //     else {
    //         $this->validate($request, [
    //             'name' => [
    //                 'max:255',
    //                 Rule::unique('products')->ignore($request->input('id'))->where(function ($query) {
    //                     return $query->where('is_active', 1);
    //                 }),
    //             ],

    //             'code' => [
    //                 'max:255',
    //                 Rule::unique('products')->ignore($request->input('id'))->where(function ($query) {
    //                     return $query->where('is_active', 1);
    //                 }),
    //             ]
    //         ]);

    //         $lims_product_data = Product::findOrFail($request->input('id'));



    //         $data = $request->except('image', 'file', 'prev_img');
    //         $data['product_barcode'] = $request->product_barcode;
    //         $data['box_barcode'] = $request->box_barcode;
    //         $data['name'] = htmlspecialchars(trim($data['name']));
    //         $data['slug'] = Str::slug($data['name'], '-');
    //         $data['slug'] = preg_replace('/[^A-Za-z0-9\-]/', '', $data['slug']);
    //         $data['slug'] = str_replace( '\/', '/', $data['slug'] );
    //         if($data['type'] == 'combo') {
    //             $data['product_list'] = implode(",", $data['product_id']);
    //             $data['variant_list'] = implode(",", $data['variant_id']);
    //             $data['qty_list'] = implode(",", $data['product_qty']);
    //             $data['price_list'] = implode(",", $data['unit_price']);
    //             $data['cost'] = $data['unit_id'] = $data['purchase_unit_id'] = $data['sale_unit_id'] = 0;
    //         }
    //         elseif($data['type'] == 'digital' || $data['type'] == 'service')
    //             $data['cost'] = $data['unit_id'] = $data['purchase_unit_id'] = $data['sale_unit_id'] = 0;

    //         if(!isset($data['featured']))
    //             $data['featured'] = 0;

    //         if(!isset($data['is_embeded']))
    //             $data['is_embeded'] = 0;

    //         if(!isset($data['promotion']))
    //             $data['promotion'] = null;

    //         if(!isset($data['is_batch']))
    //             $data['is_batch'] = null;

    //         if(!isset($data['is_imei']))
    //             $data['is_imei'] = null;

    //         if(!isset($data['is_ecommerce']))
    //             $data['is_ecommerce'] = false;

    //         if(!isset($data['is_featured']))
    //             $data['is_featured'] = false;

    //         if(!isset($data['is_sync_disable']) && \Schema::hasColumn('products', 'is_sync_disable'))
    //             $data['is_sync_disable'] = null;

    //         $data['product_details'] = str_replace('"', '@', $data['product_details']);
    //         // $data['product_details'] = $data['product_details'];
    //         if($data['starting_date'])
    //             $data['starting_date'] = date('Y-m-d', strtotime($data['starting_date']));
    //         if($data['last_date'])
    //             $data['last_date'] = date('Y-m-d', strtotime($data['last_date']));

    //         $previous_images = [];
    //         //dealing with previous images
    //         if($request->prev_img) {
    //             foreach ($request->prev_img as $key => $prev_img) {
    //                 if(!in_array($prev_img, $previous_images))
    //                     $previous_images[] = $prev_img;
    //             }
    //             $lims_product_data->image = implode(",", $previous_images);
    //             $lims_product_data->save();
    //         }
    //         else {
    //             $lims_product_data->image = null;
    //             $lims_product_data->save();
    //         }



    //         //dealing with new images
    //         if($request->image) {
    //             if ( !file_exists("public/images/product/large") && !is_dir("public/images/product/large") ) {
    //                 mkdir("public/images/product/large");
    //             }
    //             if ( !file_exists("public/images/product/medium") && !is_dir("public/images/product/medium") ) {
    //                 mkdir("public/images/product/medium");
    //             }
    //             if ( !file_exists("public/images/product/small") && !is_dir("public/images/product/small") ) {
    //                 mkdir("public/images/product/small");
    //             }
    //             $images = $request->image;
    //             $image_names = [];
    //             $length = count(explode(",", $lims_product_data->image));
    //             foreach ($images as $key => $image) {
    //                 $ext = pathinfo($image->getClientOriginalName(), PATHINFO_EXTENSION);
    //                 if(!config('database.connections.saleprosaas_landlord')) {
    //                     $imageName = date("Ymdhis") . ($length + $key+1) . '.' . $ext;
    //                     $image->move('public/images/product', $imageName);
    //                     $img_lg = Image::make('public/images/product/'. $imageName)->fit(500, 500)->save('public/images/product/large/'. $imageName, 90);
    //                     $img_md = Image::make('public/images/product/'. $imageName)->fit(250, 250)->save('public/images/product/medium/'. $imageName, 100);
    //                     $img_sm = Image::make('public/images/product/'. $imageName)->fit(100, 100)->save('public/images/product/small/'. $imageName, 100);
    //                 }else{
    //                     $imageName = $this->getTenantId() . '_' . date("Ymdhis") . ($length + $key+1) . '.' . $ext;
    //                     $image->move('public/images/product', $imageName);
    //                     $img_lg = Image::make('public/images/product/'. $imageName)->fit(500, 500)->save('public/images/product/large/'. $imageName, 90);
    //                     $img_md = Image::make('public/images/product/'. $imageName)->fit(250, 250)->save('public/images/product/medium/'. $imageName, 100);
    //                     $img_sm = Image::make('public/images/product/'. $imageName)->fit(100, 100)->save('public/images/product/small/'. $imageName, 100);
    //                 }
    //                 $image_names[] = $imageName;
    //             }
    //             if($lims_product_data->image)
    //                 $data['image'] = $lims_product_data->image. ',' . implode(",", $image_names);
    //             else
    //                 $data['image'] = implode(",", $image_names);
    //         }
    //         else
    //             $data['image'] = $lims_product_data->image;

    //         $file = $request->file;
    //         if ($file) {
    //             $ext = pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION);
    //             $fileName = strtotime(date('Y-m-d H:i:s'));
    //             $fileName = $fileName . '.' . $ext;
    //             $file->move('public/product/files', $fileName);
    //             $data['file'] = $fileName;
    //         }

    //         $old_product_variant_ids = ProductVariant::where('product_id', $request->input('id'))->pluck('id')->toArray();
    //         $new_product_variant_ids = [];
    //         //dealing with product variant
    //         if(isset($data['is_variant'])) {
    //             if(isset($data['variant_option']) && isset($data['variant_value'])) {
    //                 $data['variant_option'] = json_encode($data['variant_option']);
    //                 $data['variant_value'] = json_encode($data['variant_value']);
    //             }
    //             foreach ($data['variant_name'] as $key => $variant_name) {
    //                 $lims_variant_data = Variant::firstOrCreate(['name' => $data['variant_name'][$key]]);
    //                 $lims_product_variant_data = ProductVariant::where([
    //                                                 ['product_id', $lims_product_data->id],
    //                                                 ['variant_id', $lims_variant_data->id]
    //                                             ])->first();
    //                 if($lims_product_variant_data) {
    //                     $lims_product_variant_data->update([
    //                         'position' => $key+1,
    //                         'item_code' => $data['item_code'][$key],
    //                         'additional_cost' => $data['additional_cost'][$key],
    //                         'additional_price' => $data['additional_price'][$key]
    //                     ]);
    //                 }
    //                 else {
    //                     $lims_product_variant_data = new ProductVariant();
    //                     $lims_product_variant_data->product_id = $lims_product_data->id;
    //                     $lims_product_variant_data->variant_id = $lims_variant_data->id;
    //                     $lims_product_variant_data->position = $key + 1;
    //                     $lims_product_variant_data->item_code = $data['item_code'][$key];
    //                     $lims_product_variant_data->additional_cost = $data['additional_cost'][$key];
    //                     $lims_product_variant_data->additional_price = $data['additional_price'][$key];
    //                     $lims_product_variant_data->qty = 0;
    //                     $lims_product_variant_data->save();
    //                 }
    //                 $new_product_variant_ids[] = $lims_product_variant_data->id;
    //             }
    //         }
    //         else {
    //             $data['is_variant'] = null;
    //             $data['variant_option'] = null;
    //             $data['variant_value'] = null;
    //         }
    //         //deleting old product variant if not exist
    //         foreach ($old_product_variant_ids as $key => $product_variant_id) {
    //             if (!in_array($product_variant_id, $new_product_variant_ids))
    //                 ProductVariant::find($product_variant_id)->delete();
    //         }
    //         if(isset($data['is_diffPrice'])) {
    //             foreach ($data['diff_price'] as $key => $diff_price) {
    //                 if($diff_price) {
    //                     $lims_product_warehouse_data = Product_Warehouse::FindProductWithoutVariant($lims_product_data->id, $data['warehouse_id'][$key])->first();
    //                     if($lims_product_warehouse_data) {
    //                         $lims_product_warehouse_data->price = $diff_price;
    //                         $lims_product_warehouse_data->save();
    //                     }
    //                     else {
    //                         Product_Warehouse::create([
    //                             "product_id" => $lims_product_data->id,
    //                             "warehouse_id" => $data["warehouse_id"][$key],
    //                             "qty" => 0,
    //                             "price" => $diff_price
    //                         ]);
    //                     }
    //                 }
    //             }
    //         }
    //         else {
    //             $data['is_diffPrice'] = false;
    //             foreach ($data['warehouse_id'] as $key => $warehouse_id) {
    //                 $lims_product_warehouse_data = Product_Warehouse::FindProductWithoutVariant($lims_product_data->id, $warehouse_id)->first();
    //                 if($lims_product_warehouse_data) {
    //                     $lims_product_warehouse_data->price = null;
    //                     $lims_product_warehouse_data->save();
    //                 }
    //             }
    //         }
    //         $lims_product_data->update($data);
    //                     // ----------------------
    //         // UPDATE INITIAL STOCK
    //         // ----------------------
    //         if (isset($data['is_initial_stock']) && $data['is_initial_stock'] == 1) {
    //              info('ini');
    //             $initial_stock_total = 0;

    //             // Ensure arrays exist
    //             $warehouse_ids = $request->stock_warehouse_id ?? [];
    //             $stock_values   = $request->stock ?? [];

    //             foreach ($warehouse_ids as $key => $warehouse_id) {

    //                 $stock_qty = (float)($stock_values[$key] ?? 0);

    //                 if ($stock_qty > 0) {

    //                     // Update or create warehouse stock record
    //                     $pw = Product_Warehouse::firstOrCreate(
    //                         [
    //                             'product_id'   => $lims_product_data->id,
    //                             'warehouse_id' => $warehouse_id
    //                         ],
    //                         [
    //                             'qty' => 0,
    //                             'price' => null
    //                         ]
    //                     );

    //                     // Update warehouse stock qty
    //                     $pw->qty += $stock_qty;
    //                     $pw->save();

    //                     $initial_stock_total += $stock_qty;
    //                 }
    //             }
    //             info($initial_stock_total);
    //             // Update product total qty
    //             if ($initial_stock_total > 0) {
    //                 $lims_product_data->qty += $initial_stock_total;
    //                 $lims_product_data->save();
    //             }
    //         }
    //         if ($request->has('tax_id')) {
    //             if (is_array($request->tax_id)) {
    //                 $lims_product_data->product_taxes()->sync($request->tax_id);
    //             } else {
    //                 // fallback for single tax_id (if you still support it)
    //                 $lims_product_data->product_taxes()->sync([$request->tax_id]);
    //             }
    //         } else {
    //             // 🟥 If no taxes selected, detach all
    //             $lims_product_data->product_taxes()->detach();
    //         }
    //         //inserting data for custom field
    //         $custom_field_data = [];
    //         $custom_fields = CustomField::where('belongs_to', 'product')->select('name', 'type')->get();
    //         foreach ($custom_fields as $type => $custom_field) {
    //             $field_name = str_replace(' ', '_', strtolower($custom_field->name));
    //             if(isset($data[$field_name])) {
    //                 if($custom_field->type == 'checkbox' || $custom_field->type == 'multi_select')
    //                     $custom_field_data[$field_name] = implode(",", $data[$field_name]);
    //                 else
    //                     $custom_field_data[$field_name] = $data[$field_name];
    //             }
    //         }
    //         if(count($custom_field_data))
    //             DB::table('products')->where('id', $lims_product_data->id)->update($custom_field_data);
    //         $this->cacheForget('product_list');
    //         $this->cacheForget('product_list_with_variant');
    //         \Session::flash('edit_message', 'Product updated successfully');
    //     }
    // }

    public function generateCode()
    {
        $id = Keygen::numeric(8)->generate();
        return $id;
    }

    public function search(Request $request)
    {
        $product_code = explode(" ", $request['data']);
        $lims_product_data = Product::where('code', $product_code[0])->first();

        $product[] = $lims_product_data->name;
        $product[] = $lims_product_data->code;
        $product[] = $lims_product_data->qty;
        $product[] = $lims_product_data->price;
        $product[] = $lims_product_data->id;
        return $product;
    }

    public function saleUnit($id)
    {
        $unit = Unit::where("base_unit", $id)->orWhere('id', $id)->pluck('unit_name','id');
        return json_encode($unit);
    }

    public function getData($id, $variant_id)
    {
        if($variant_id) {
            $data = Product::join('product_variants', 'products.id', 'product_variants.product_id')
                ->select('products.name', 'product_variants.item_code')
                ->where([
                    ['products.id', $id],
                    ['product_variants.variant_id', $variant_id]
                ])->first();
            $data->code = $data->item_code;
        }
        else
            $data = Product::select('name', 'code')->find($id);
        return $data;
    }

    public function productWarehouseData($id)
    {
        $warehouse = [];
        $qty = [];
        $batch = [];
        $expired_date = [];
        $imei_number = [];
        $warehouse_name = [];
        $variant_name = [];
        $variant_qty = [];
        $product_warehouse = [];
        $product_variant_warehouse = [];
        $lims_product_data = Product::select('id', 'is_variant')->find($id);
        if($lims_product_data->is_variant) {
            $lims_product_variant_warehouse_data = Product_Warehouse::where('product_id', $lims_product_data->id)->orderBy('warehouse_id')->get();
            $lims_product_warehouse_data = Product_Warehouse::select('warehouse_id', DB::raw('sum(qty) as qty'))->where('product_id', $id)->groupBy('warehouse_id')->get();
            foreach ($lims_product_variant_warehouse_data as $key => $product_variant_warehouse_data) {
                $lims_warehouse_data = Warehouse::find($product_variant_warehouse_data->warehouse_id);
                $lims_variant_data = Variant::find($product_variant_warehouse_data->variant_id);
                $warehouse_name[] = $lims_warehouse_data->name;
                $variant_name[] = $lims_variant_data->name;
                $variant_qty[] = $product_variant_warehouse_data->qty;
            }
        }
        else {
            $lims_product_warehouse_data = Product_Warehouse::where('product_id', $id)->orderBy('warehouse_id', 'asc')->get();
        }
        foreach ($lims_product_warehouse_data as $key => $product_warehouse_data) {
            $lims_warehouse_data = Warehouse::find($product_warehouse_data->warehouse_id);
            if($product_warehouse_data->product_batch_id) {
                $product_batch_data = ProductBatch::select('batch_no', 'expired_date')->find($product_warehouse_data->product_batch_id);
                $batch_no = $product_batch_data->batch_no;
                $expiredDate = date(config('date_format'), strtotime($product_batch_data->expired_date));
            }
            else {
                $batch_no = 'N/A';
                $expiredDate = 'N/A';
            }
            $warehouse[] = $lims_warehouse_data->name;
            $batch[] = $batch_no;
            $expired_date[] = $expiredDate;
            $qty[] = $product_warehouse_data->qty;
            if($product_warehouse_data->imei_number)
                $imei_number[] = $product_warehouse_data->imei_number;
            else
                $imei_number[] = 'N/A';
        }

        $product_warehouse = [$warehouse, $qty, $batch, $expired_date, $imei_number];
        $product_variant_warehouse = [$warehouse_name, $variant_name, $variant_qty];
        return ['product_warehouse' => $product_warehouse, 'product_variant_warehouse' => $product_variant_warehouse];
    }

    public function printBarcode(Request $request)
    {
        if($request->input('data'))
            $preLoadedproduct = $this->limsProductSearch($request);
        else
            $preLoadedproduct = null;
        $lims_product_list_without_variant = $this->productWithoutVariant();
        $lims_product_list_with_variant = $this->productWithVariant();

        return view('backend.product.print_barcode', compact('lims_product_list_without_variant', 'lims_product_list_with_variant', 'preLoadedproduct'));
    }

    public function productWithoutVariant()
    {
        return Product::ActiveStandard()->select('id', 'name', 'code')
                ->whereNull('is_variant')->get();
    }

    public function productWithVariant()
    {
        return Product::join('product_variants', 'products.id', 'product_variants.product_id')
                ->ActiveStandard()
                ->whereNotNull('is_variant')
                ->select('products.id', 'products.name', 'product_variants.item_code')
                ->orderBy('position')->get();
    }

    public function limsProductSearch(Request $request)
    {
        $product_code = explode("(", $request['data']);
        $product_code[0] = rtrim($product_code[0], " ");
        $lims_product_data = Product::where([
            ['code', $product_code[0] ],
            ['is_active', true]
        ])->first();
        if(!$lims_product_data) {
            $lims_product_data = Product::join('product_variants', 'products.id', 'product_variants.product_id')
                ->select('products.*', 'product_variants.item_code', 'product_variants.variant_id', 'product_variants.additional_price')
                ->where('product_variants.item_code', $product_code[0])
                ->first();

            $variant_id = $lims_product_data->variant_id;
            $additional_price = $lims_product_data->additional_price;
        }
        else {
            $variant_id = '';
            $additional_price = 0;
        }
        $product[] = $lims_product_data->name;
        if($lims_product_data->is_variant)
            $product[] = $lims_product_data->item_code;
        else
            $product[] = $lims_product_data->code;

        $product[] = $lims_product_data->price + $additional_price;
        $product[] = DNS1D::getBarcodePNG($lims_product_data->code, $lims_product_data->barcode_symbology);
        $product[] = $lims_product_data->promotion_price;
        $product[] = config('currency');
        $product[] = config('currency_position');
        $product[] = $lims_product_data->qty;
        $product[] = $lims_product_data->id;
        $product[] = $variant_id;
        return $product;
    }

    /*public function getBarcode()
    {
        return DNS1D::getBarcodePNG('72782608', 'C128');
    }*/

    public function checkBatchAvailability($product_id, $batch_no, $warehouse_id)
    {
        $product_batch_data = ProductBatch::where([
            ['product_id', $product_id],
            ['batch_no', $batch_no]
        ])->first();
        if($product_batch_data) {
            $product_warehouse_data = Product_Warehouse::select('qty')
            ->where([
                ['product_batch_id', $product_batch_data->id],
                ['warehouse_id', $warehouse_id]
            ])->first();
            if($product_warehouse_data) {
                $data['qty'] = $product_warehouse_data->qty;
                $data['product_batch_id'] = $product_batch_data->id;
                $data['expired_date'] = date(config('date_format'), strtotime($product_batch_data->expired_date));
                $data['message'] = 'ok';
            }
            else {
                $data['qty'] = 0;
                $data['message'] = 'This Batch does not exist in the selected warehouse!';
            }
        }
        else {
            $data['message'] = 'Wrong Batch Number!';
        }
        return $data;
    }

    public function importProduct(Request $request)
    {
        //get file
        $upload=$request->file('file');
        $ext = pathinfo($upload->getClientOriginalName(), PATHINFO_EXTENSION);
        if($ext != 'csv')
            return redirect()->back()->with('message', 'Please upload a CSV file');

        $filePath=$upload->getRealPath();
        //open and read
        $file=fopen($filePath, 'r');
        $header= fgetcsv($file);
        $escapedHeader=[];
        //validate
        foreach ($header as $key => $value) {
            $lheader=strtolower($value);
            $escapedItem=preg_replace('/[^a-z]/', '', $lheader);
            array_push($escapedHeader, $escapedItem);
        }
        //looping through other columns
        while($columns=fgetcsv($file))
        {
            foreach ($columns as $key => $value) {
                $value=preg_replace('/\D/','',$value);
            }
           $data= array_combine($escapedHeader, $columns);

           if($data['brand'] != 'N/A' && $data['brand'] != ''){
                $lims_brand_data = Brand::firstOrCreate(['title' => $data['brand'], 'is_active' => true]);
                $brand_id = $lims_brand_data->id;
           }
            else
                $brand_id = null;

           $lims_category_data = Category::firstOrCreate(['name' => $data['category'], 'is_active' => true]);

           $lims_unit_data = Unit::where('unit_code', $data['unitcode'])->first();
           if(!$lims_unit_data)
                return redirect()->back()->with('not_permitted', 'Unit code does not exist in the database.');

           $product = Product::firstOrNew([ 'name'=>$data['name'], 'is_active'=>true ]);
            if($data['image'])
                $product->image = $data['image'];
            else
                $product->image = 'zummXD2dvAtI.png';

           $product->name = htmlspecialchars(trim($data['name']));
           $product->code = $data['code'];
           $product->type = strtolower($data['type']);
           $product->barcode_symbology = 'C128';
           $product->brand_id = $brand_id;
           $product->category_id = $lims_category_data->id;
           $product->unit_id = $lims_unit_data->id;
           $product->purchase_unit_id = $lims_unit_data->id;
           $product->sale_unit_id = $lims_unit_data->id;
           $product->cost = str_replace(",","",$data['cost']);
           $product->price = str_replace(",","",$data['price']);
           $product->tax_method = 1;
           $product->qty = 0;
           $product->product_details = $data['productdetails'];
           $product->is_active = true;
           $product->save();
           //fetching warehouse ids
           $warehouse_ids = Warehouse::where('is_active', true)->pluck('id');
           //dealing with variants
           if($data['variantvalue'] && $data['variantname']) {
                $variantInfo = explode(",", $data['variantvalue']);
                foreach ($variantInfo as $key => $info) {
                    $variant_option[] = strtok($info, "[");
                    $variant_value[] = str_replace("/", ",", substr($info, strpos($info, "[")+1, (strpos($info, "]") - strpos($info, "[") - 1)));
                }
                $product->variant_option = json_encode($variant_option);
                $product->variant_value = json_encode($variant_value);
                $product->is_variant = true;
                $product->save();

                $variant_names = explode(",", $data['variantname']);
                $item_codes = explode(",", $data['itemcode']);
                $additional_costs = explode(",", $data['additionalcost']);
                $additional_prices = explode(",", $data['additionalprice']);
                foreach ($variant_names as $key => $variant_name) {
                    $variant = Variant::firstOrCreate(['name' => $variant_name]);
                    if($data['itemcode'])
                        $item_code = $item_codes[$key];
                    else
                        $item_code = $variant_name . '-' . $data['code'];

                    if($data['additionalcost'])
                        $additional_cost = $additional_costs[$key];
                    else
                        $additional_cost = 0;

                    if($data['additionalprice'])
                        $additional_price = $additional_prices[$key];
                    else
                        $additional_price = 0;

                    ProductVariant::create([
                        'product_id' => $product->id,
                        'variant_id' => $variant->id,
                        'position' => $key + 1,
                        'item_code' => $item_code,
                        'additional_cost' => $additional_cost,
                        'additional_price' => $additional_price,
                        'qty' => 0
                    ]);
                    //inserting data to product warehouse
                    if(config('without_stock') == 'yes') {
                        foreach ($warehouse_ids as $key => $warehouse_id) {
                            Product_Warehouse::create([
                                'product_id' => $product->id,
                                'variant_id' => $variant->id,
                                'warehouse_id' => $warehouse_id,
                                'qty' => 0
                            ]);
                        }
                    }
                }
           }
           elseif(config('without_stock') == 'yes') {
                foreach ($warehouse_ids as $key => $warehouse_id) {
                    Product_Warehouse::create([
                        'product_id' => $product->id,
                        'warehouse_id' => $warehouse_id,
                        'qty' => 0
                    ]);
                }
            }
         }
         $this->cacheForget('product_list');
         $this->cacheForget('product_list_with_variant');
         return redirect('products')->with('import_message', 'Product imported successfully');
    }

    public function deleteBySelection(Request $request)
    {
        $product_id = $request['productIdArray'];
        foreach ($product_id as $id) {
            $lims_product_data = Product::findOrFail($id);
            $lims_product_data->is_active = false;
            $lims_product_data->save();

            if($lims_product_data->image) {
                $images = explode(",", $lims_product_data->image);
                foreach ($images as $image) {
                    $this->fileDelete('images/product/', $image);
                }
            }
        }
        $this->cacheForget('product_list');
        $this->cacheForget('product_list_with_variant');
        return 'Product deleted successfully!';
    }

    public function destroy($id)
    {
        if(!env('USER_VERIFIED')) {
            return redirect()->back()->with('not_permitted', 'This feature is disable for demo!');
        }
        else {
            $lims_product_data = Product::findOrFail($id);
            $lims_product_data->is_active = false;
            if($lims_product_data->image != 'zummXD2dvAtI.png') {
                $images = explode(",", $lims_product_data->image);
                foreach ($images as $key => $image) {
                    $this->fileDelete('images/product/', $image);
                    $this->fileDelete('images/product/large/', $image);
                    $this->fileDelete('images/product/medium/', $image);
                    $this->fileDelete('images/product/small/', $image);
                }
            }
            $lims_product_data->save();
            $this->cacheForget('product_list');
            $this->cacheForget('product_list_with_variant');
            return redirect('products')->with('message', 'Product deleted successfully');
        }
    }
}
