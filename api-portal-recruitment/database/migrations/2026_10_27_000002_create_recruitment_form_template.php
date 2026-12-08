<?php

use App\Models\MstRecruitmentFormModel;
use App\Models\MstRecruitmentFormTemplateModel;
use App\Support\DefaultRecruitmentForms;
use App\Support\RecruitmentFormCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dynamic candidate forms. Every key is a generated kode (App\Models\Concerns\GeneratesSequentialKode):
 * - mst_recruitment_form_template (RFT001): a set of forms; one is the default.
 * - mst_recruitment_form (RFM001): a form of a set; jenis_form = its kind (App\Enums\CandidateForm), one per kind in a set, NULL =
 *   a custom form.
 * - mst_recruitment_form_section (RFS001) → mst_recruitment_form_field (RFF001) → mst_recruitment_form_field_option (RFO001): the
 *   content.
 * - trn_candidate_form_answer: a candidate's answers, per field (and row / column).
 * - mst_recruitment_template.kode_form_template: the set a recruitment template uses; its step forms and the candidates' forms now
 *   point at a form (kode_form), jenis_form is copied from it (NULL for a custom form).
 * The Default Form Template is created with the five forms of the brief (App\Support\DefaultRecruitmentForms) and every existing
 * recruitment template, step form and candidate form is pointed at it.
 */
return new class extends Migration
{
    private function base(Blueprint $table, string $comment): void
    {
        $table->engine = 'InnoDB';
        $table->charset = 'utf8mb4';
        $table->collation = 'utf8mb4_general_ci';
        $table->comment($comment);
    }

    private function audit(Blueprint $table, string $name, string $hrMaster): void
    {
        $table->dateTime('created_at')->nullable();
        $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
        $table->dateTime('updated_at')->nullable();
        $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
        foreach (['created_by', 'updated_by'] as $column) {
            $table->foreign($column, "FK_{$name}_{$column}_to_biodata")
                ->references('nik')->on("{$hrMaster}.mst_biodata")
                ->onUpdate('cascade');
        }
    }

    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        Schema::create('mst_recruitment_form_template', function (Blueprint $table) use ($hrMaster) {
            $this->base($table, 'Set of candidate forms a recruitment template picks');

            $table->string('kode', 10)->primary()->comment('RFT001, generated');
            $table->string('nama', 150);
            $table->text('deskripsi')->nullable();
            $table->boolean('is_default')->default(false)->comment('Preselected for new recruitment templates; one at most, enforced in the application');
            $table->boolean('aktif')->default(true);
            $this->audit($table, 'mst_recruitment_form_template', $hrMaster);
        });

        Schema::create('mst_recruitment_form', function (Blueprint $table) use ($hrMaster) {
            $this->base($table, 'A candidate form of a form template');

            $table->string('kode', 10)->primary()->comment('RFM001, generated');
            $table->string('kode_form_template', 10)->comment('FK to mst_recruitment_form_template.kode');
            $table->string('nama', 150);
            $table->text('deskripsi')->nullable()->comment('Instructions shown above the form');
            $table->string('jenis_form', 30)->nullable()->comment('App\Enums\CandidateForm value; NULL = custom form (answers only stored)');
            $table->enum('diisi_di', ['portal_1', 'portal_2'])->default('portal_2')->comment('Portal 1 = with the application, Portal 2 = after login');
            $table->json('tahapan_diizinkan')->nullable()->comment('App\Enums\RecruitmentStep values the form may sit on; NULL = any');
            $table->unsignedSmallInteger('urutan')->default(1);
            $table->boolean('aktif')->default(true)->comment('An inactive form cannot be picked for new recruitment templates');
            $this->audit($table, 'mst_recruitment_form', $hrMaster);

            $table->unique(['kode_form_template', 'jenis_form'], 'unique_mst_recruitment_form_by_template_jenis');
            $table->foreign('kode_form_template', 'FK_mst_recruitment_form_to_form_template')
                ->references('kode')->on('mst_recruitment_form_template')
                ->onUpdate('cascade')->onDelete('cascade');
        });

        Schema::create('mst_recruitment_form_section', function (Blueprint $table) use ($hrMaster) {
            $this->base($table, 'Sections of a candidate form');

            $table->string('kode', 10)->primary()->comment('RFS001, generated');
            $table->string('kode_form', 10)->comment('FK to mst_recruitment_form.kode');
            $table->string('judul', 150);
            $table->text('deskripsi')->nullable();
            $table->unsignedSmallInteger('urutan');
            $table->boolean('berulang')->default(false)->comment('The candidate adds rows (family, experiences, ...)');
            $table->unsignedSmallInteger('min_baris')->nullable();
            $table->unsignedSmallInteger('max_baris')->nullable()->comment('NULL = no limit');
            $table->string('binding', 30)->nullable()->comment('Repeatable group the rows fill (App\Support\RecruitmentFormCatalog::GROUPS)');
            $table->enum('tampilan', ['fields', 'table'])->default('fields')->comment('table = every field is a row, kolom are the columns');
            $table->json('kolom')->nullable()->comment('[{kode, label}] of a table section, e.g. current / expected');
            $table->json('tampil_jika')->nullable()->comment('{field, operator, nilai}: shown only when the condition holds');
            $this->audit($table, 'mst_recruitment_form_section', $hrMaster);

            $table->foreign('kode_form', 'FK_mst_recruitment_form_section_to_form')
                ->references('kode')->on('mst_recruitment_form')
                ->onUpdate('cascade')->onDelete('cascade');
        });

        Schema::create('mst_recruitment_form_field', function (Blueprint $table) use ($hrMaster) {
            $this->base($table, 'Fields of a candidate form section');

            $table->string('kode', 10)->primary()->comment('RFF001, generated');
            $table->string('kode_section', 10)->comment('FK to mst_recruitment_form_section.kode');
            $table->string('kode_field', 50)->comment('Answer key, unique in the form');
            $table->string('label', 150);
            $table->string('tipe', 20)->comment('App\Support\RecruitmentFormCatalog::FIELD_TYPES');
            $table->boolean('wajib')->default(false);
            $table->boolean('sistem')->default(false)->comment('A later step needs it: cannot be removed, deactivated or made optional');
            $table->string('binding', 60)->nullable()->comment('System column the answer also fills (App\Support\RecruitmentFormCatalog)');
            $table->string('sumber_opsi', 30)->nullable()->comment('Master list a choice field reads; NULL = its own options');
            $table->string('placeholder', 150)->nullable();
            $table->string('bantuan', 255)->nullable()->comment('Help text under the field');
            $table->enum('lebar', ['full', 'half', 'third'])->default('full');
            $table->unsignedInteger('max_panjang')->nullable();
            $table->decimal('min_nilai', 18, 2)->nullable();
            $table->decimal('max_nilai', 18, 2)->nullable();
            $table->string('file_tipe', 100)->nullable()->comment('Allowed extensions, comma separated');
            $table->unsignedInteger('file_max_kb')->nullable();
            $table->json('tampil_jika')->nullable()->comment('{field, operator, nilai}: shown only when the condition holds');
            $table->unsignedSmallInteger('urutan');
            $table->boolean('aktif')->default(true);
            $this->audit($table, 'mst_recruitment_form_field', $hrMaster);

            $table->foreign('kode_section', 'FK_mst_recruitment_form_field_to_section')
                ->references('kode')->on('mst_recruitment_form_section')
                ->onUpdate('cascade')->onDelete('cascade');
        });

        Schema::create('mst_recruitment_form_field_option', function (Blueprint $table) use ($hrMaster) {
            $this->base($table, 'Manual options of a choice field');

            $table->string('kode', 10)->primary()->comment('RFO001, generated');
            $table->string('kode_field', 10)->comment('FK to mst_recruitment_form_field.kode');
            $table->string('nilai', 50);
            $table->string('label', 150);
            $table->unsignedSmallInteger('urutan');
            $this->audit($table, 'mst_recruitment_form_field_option', $hrMaster);

            $table->foreign('kode_field', 'FK_mst_recruitment_form_field_option_to_field')
                ->references('kode')->on('mst_recruitment_form_field')
                ->onUpdate('cascade')->onDelete('cascade');
        });

        Schema::create('trn_candidate_form_answer', function (Blueprint $table) use ($hrMaster) {
            $this->base($table, "A candidate's answer to one form field");

            $table->id();
            $table->string('kode_candidate', 14)->comment('FK to trn_candidate.kode');
            $table->string('kode_form', 10)->comment('FK to mst_recruitment_form.kode');
            $table->string('kode_field', 10)->comment('FK to mst_recruitment_form_field.kode');
            $table->unsignedSmallInteger('baris')->default(0)->comment('Row of a repeatable section, 0 otherwise');
            $table->string('kolom', 30)->nullable()->comment('Column of a table section, NULL otherwise');
            $table->text('nilai')->nullable();
            $table->string('file_path', 255)->nullable();
            $this->audit($table, 'trn_candidate_form_answer', $hrMaster);

            $table->unique(['kode_candidate', 'kode_field', 'baris', 'kolom'], 'unique_trn_candidate_form_answer_by_cell');
            $table->index(['kode_candidate', 'kode_form'], 'index_trn_candidate_form_answer_by_candidate_form');
            $table->foreign('kode_candidate', 'FK_trn_candidate_form_answer_to_candidate')
                ->references('kode')->on('trn_candidate')
                ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('kode_form', 'FK_trn_candidate_form_answer_to_form')
                ->references('kode')->on('mst_recruitment_form')
                ->onUpdate('cascade');
            $table->foreign('kode_field', 'FK_trn_candidate_form_answer_to_field')
                ->references('kode')->on('mst_recruitment_form_field')
                ->onUpdate('cascade');
        });

        Schema::table('mst_recruitment_template', function (Blueprint $table) {
            $table->string('kode_form_template', 10)->nullable()->after('is_default')
                ->comment('Form set the steps pick their forms from (FK to mst_recruitment_form_template.kode)');
            $table->foreign('kode_form_template', 'FK_mst_recruitment_template_to_form_template')
                ->references('kode')->on('mst_recruitment_form_template')
                ->onUpdate('cascade');
        });

        foreach (['mst_recruitment_template_step_form', 'trn_candidate_form'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->string('kode_form', 10)->nullable()->after('jenis_form')->comment('FK to mst_recruitment_form.kode');
                $table->foreign('kode_form', "FK_{$name}_to_form")
                    ->references('kode')->on('mst_recruitment_form')
                    ->onUpdate('cascade');
            });
            DB::statement("ALTER TABLE `$name` MODIFY `jenis_form` VARCHAR(30) NULL COMMENT 'App\\\\Enums\\\\CandidateForm value, copied from the form; NULL = custom form'");
        }
        Schema::table('mst_recruitment_template_step_form', function (Blueprint $table) {
            $table->unique(['kode_template', 'kode_form'], 'unique_mst_recruitment_template_step_form_by_kode_form');
        });
        Schema::table('trn_candidate_form', function (Blueprint $table) {
            $table->unique(['kode_candidate', 'kode_form'], 'unique_trn_candidate_form_by_candidate_kode_form');
        });

        $this->seedDefault();
    }

    /** The Default Form Template with the five forms, and every existing template and form pointed at it. */
    private function seedDefault(): void
    {
        DB::transaction(function () {
            $template = MstRecruitmentFormTemplateModel::createWithKode([
                'nama' => 'Default Form Template',
                'deskripsi' => 'The standard candidate forms: profile, candidate data, application, C&B and administration.',
                'is_default' => true,
                'aktif' => true,
            ]);

            $kodeByJenis = [];
            foreach (DefaultRecruitmentForms::forms() as $i => $definition) {
                $form = MstRecruitmentFormModel::createWithKode([
                    'kode_form_template' => $template->kode,
                    'nama' => $definition['nama'],
                    'deskripsi' => $definition['deskripsi'],
                    'jenis_form' => $definition['jenis_form'],
                    'diisi_di' => RecruitmentFormCatalog::filledIn($definition['jenis_form']),
                    'tahapan_diizinkan' => RecruitmentFormCatalog::allowedSteps($definition['jenis_form']),
                    'urutan' => $i + 1,
                    'aktif' => true,
                ]);
                $form->syncSections($definition['sections'], null);
                $kodeByJenis[$definition['jenis_form']] = $form->kode;
            }

            DB::table('mst_recruitment_template')->update(['kode_form_template' => $template->kode]);
            foreach ($kodeByJenis as $jenis => $kode) {
                DB::table('mst_recruitment_template_step_form')->where('jenis_form', $jenis)->update(['kode_form' => $kode]);
                DB::table('trn_candidate_form')->where('jenis_form', $jenis)->update(['kode_form' => $kode]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate_form', function (Blueprint $table) {
            $table->dropUnique('unique_trn_candidate_form_by_candidate_kode_form');
        });
        Schema::table('mst_recruitment_template_step_form', function (Blueprint $table) {
            $table->dropUnique('unique_mst_recruitment_template_step_form_by_kode_form');
        });
        foreach (['mst_recruitment_template_step_form', 'trn_candidate_form'] as $name) {
            // custom forms have no kind and cannot go back
            DB::table($name)->whereNull('jenis_form')->delete();
            DB::statement("ALTER TABLE `$name` MODIFY `jenis_form` VARCHAR(30) NOT NULL COMMENT 'App\\\\Enums\\\\CandidateForm value'");
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropForeign("FK_{$name}_to_form");
                $table->dropColumn('kode_form');
            });
        }
        Schema::table('mst_recruitment_template', function (Blueprint $table) {
            $table->dropForeign('FK_mst_recruitment_template_to_form_template');
            $table->dropColumn('kode_form_template');
        });
        Schema::dropIfExists('trn_candidate_form_answer');
        Schema::dropIfExists('mst_recruitment_form_field_option');
        Schema::dropIfExists('mst_recruitment_form_field');
        Schema::dropIfExists('mst_recruitment_form_section');
        Schema::dropIfExists('mst_recruitment_form');
        Schema::dropIfExists('mst_recruitment_form_template');
    }
};
