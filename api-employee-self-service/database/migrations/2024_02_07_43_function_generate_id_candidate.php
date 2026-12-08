<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;

class CreateFunctionGenerateIdCandidate extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        $front_code = 'CANDIDATE';
        DB::unprepared("
        CREATE FUNCTION generate_id_candidate()
        RETURNS VARCHAR(255) CHARSET utf8mb3 COLLATE utf8mb3_general_ci
        BEGIN
            SET @front_code = $front_code;
            SET @default_increment = '001';
            SET @length_of_low_time_uuid = 8;
            SET @random_chars = '';
            SET @max_sequence = '1';

            SET @curr_year = YEAR(CURRENT_DATE());
            SET @curr_month = DATE_FORMAT(CURRENT_DATE(), '%m');

            SET @length_of_code = LENGTH(CONCAT(@front_code, @curr_year, @curr_month));
            SET @start_substring = @length_of_code + 1;

            SET @len_default_increment = LENGTH(@default_increment);

            SET @max_length_of_new_id = @length_of_code + @len_default_increment;
            SET @default_new_id = CONCAT(@front_code, @curr_year, @curr_month, @default_increment);

            SET @low_time_uuid = LEFT(UUID(), @length_of_low_time_uuid);

            SET @length_random_chars = @max_length_of_new_id - @length_of_low_time_uuid;
            SET @last_sequence = (SELECT LPAD(MAX(SUBSTRING(id, @start_substring, @max_length_of_new_id)) + 1, @len_default_increment + 1, '0')
                FROM candidate
                WHERE LEFT(id, @length_of_code) = CONCAT(@front_code, @curr_year, @curr_month)
            );

            # set max sequence by length of default increment
            # ex : default = 001, max sequence will be 1000
            # ex : default = 0001, max sequence will be 10000
            WHILE LENGTH(@max_sequence) <= @len_default_increment DO
                SET @max_sequence = CONCAT(@max_sequence, 0);
            END WHILE;

            # set random_chars if last sequence of data is reach max of length data type
            # max length data type = 16
            # ex
            # default = 001
            # last sequence = 999
            # max sequence = 1000
            # 1000 is reach limited data type length
            # so i create random char + uuid to handle it but still unique
            IF @last_sequence = @max_sequence THEN
            WHILE LENGTH(@random_chars) < @length_random_chars DO
                SET @random_chars = CONCAT(@random_chars,
                CHAR(
                    CASE
                        WHEN RAND() * 3 <= 1 THEN FLOOR(RAND() * 10) + 48  -- For 0-9
                        WHEN RAND() * 3 <= 2 THEN FLOOR(RAND() * 26) + 65  -- For A-Z
                        ELSE FLOOR(RAND() * 26) + 97  -- For a-z
                    END
                )
                );
            END WHILE;
            END IF;

            #query return random char or new sequence ID
            RETURN (
                IF(@random_chars != ''
                , CONCAT(@random_chars, @low_time_uuid)
                , (SELECT IFNULL(
                        UPPER(
                            CONCAT(
                                SUBSTRING(id, 1, @length_of_code),
                    LPAD(MAX(SUBSTRING(id, @start_substring, @max_length_of_new_id)) + 1, @len_default_increment, '0')
                            )
                        ),
                        @default_new_id
                    )
                    FROM candidate
                    WHERE LEFT(id, @length_of_code) = CONCAT(@front_code, @curr_year, @curr_month))
                )
            );
        END
        ");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::unprepared('DROP FUNCTION IF EXISTS generate_id_candidate');
    }
}
