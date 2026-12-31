<?php

use App\Models\NotificationTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The words first: a shop with other columns stops here, before a table is made.
        NotificationTemplate::firstOrNew(['key' => 'bxstock_free'])->forceFill(['subject' => 'A place is open for you: {{ $product }}', 'body' => "# It is your turn\n\n**{{ \$product }}** has an open place, and it is kept for you until **{{ \$until }}**. Nobody else can take it before.\n\n<div class=\"action\">\n<a class=\"button button-blue\" href=\"{{ \$url }}\">\nOrder it\n</a>\n</div>\n\nYou do not need it any more? Then give it to the next one in line, on the same page.", 'enabled' => true, 'mail_enabled' => 'choice_on', 'in_app_enabled' => 'choice_on', 'in_app_title' => 'A place is open for you', 'in_app_body' => '{{ $product }} is kept for you until {{ $until }}.', 'in_app_url' => '{{ $url }}', 'edit_preference_message' => 'Tell me when a place I wait for is open'])->save();
        Schema::create('ext_bloxent_stock_pools', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->decimal('size', 14, 2);
            $table->string('unit', 20)->nullable();
            $table->timestamps();
        });
        // How much one piece of a product takes from the pool. A product is in one pool at most.
        Schema::create('ext_bloxent_stock_parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pool_id')->constrained('ext_bloxent_stock_pools')->cascadeOnDelete();
            $table->foreignId('product_id')->unique()->constrained('products')->cascadeOnDelete();
            $table->decimal('takes', 14, 2);
        });
        Schema::create('ext_bloxent_stock_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->json('products')->nullable();
            $table->json('categories')->nullable();
            $table->unsignedInteger('most')->nullable();
            $table->unsignedInteger('ever')->nullable();
            $table->unsignedInteger('days')->nullable();
            $table->json('needs')->nullable();
            $table->boolean('is_on')->default(true);
            $table->timestamps();
        });
        Schema::create('ext_bloxent_stock_waits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            // waits, free (a place is kept), bought, missed, left
            $table->string('state', 8)->default('waits')->index();
            $table->timestamp('until')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'state', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['waits', 'rules', 'parts', 'pools'] as $one) {
            Schema::dropIfExists("ext_bloxent_stock_$one");
        }
        NotificationTemplate::where('key', 'bxstock_free')->delete();
    }
};
