<?php
namespace CourseCustomizer;

if (!defined("ABSPATH")) {
    exit(); // Exit if accessed directly
}
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
class ASTCC_Reports 
{
  private $database_manager;

  public function __construct(?ASTCC_Database_Manager $database_manager = null){
    
    $this->database_manager = $database_manager ?? new ASTCC_Database_Manager();
     
    add_action( 'admin_post_download_admin_report', [ $this, 'handle_report_download' ] );
  }

  public function handle_report_download() {

          if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( $_POST['_wpnonce'], 'download_admin_report_nonce' ) ) {
              wp_die( 'Security check failed!' );
          }

          if ( ! current_user_can( 'manage_options' ) ) { 
              wp_die( 'You do not have permission to perform this action.' );
          }

          $raw_selected_exercises = isset( $_POST['exercises'] ) ? (array) $_POST['exercises'] : [];
          $sanitized_selected_exercises = array_map('sanitize_text_field', $raw_selected_exercises);
          $selected_exercises_ids = array_map('intval', $sanitized_selected_exercises);
          $spreadsheet = $this->build_report_spreadsheet($selected_exercises_ids);
          if ( $spreadsheet === null ) {
            wp_die( 'No results found for the selected exercises.' );
          }

          // 5. Send Headers to Browser
          $filename = 'admin-report-' . date( 'Y-m-d_H-i-s' ) . '.xlsx';

          // Clear every open output buffer before sending the download.
          while ( ob_get_level() > 0 ) {
              ob_end_clean();
          }

          nocache_headers();
          header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
          header( 'Content-Disposition: attachment;filename="' . $filename . '"' );
          header( 'X-Content-Type-Options: nosniff' );


          // 6. Save to 'php://output'
          // This special stream writes directly to the browser response
          $writer = new Xlsx( $spreadsheet );
          $writer->save( 'php://output' );

          // 7. Stop execution
          // This is crucial to prevent WordPress from adding any HTML footer
          exit;
      }

  /**
   * Builds the admin report. Each user/exercise cell holds only that user's latest
   * attempt, as ordered by the result query (result_date DESC, result_id DESC).
   */
  public function build_report_spreadsheet(array $selected_exercises_ids): ?Spreadsheet
  {
      $selected_exercises_db = $this->database_manager->get_exercises_by_id($selected_exercises_ids);

      $selected_exercises = array_column($selected_exercises_db, null, 'exercise_id');
      $spreadsheet = new Spreadsheet();
      $sheet = $spreadsheet->getActiveSheet();
      $sheet->setTitle( 'דו"ח סקר מתאמנים' );
      $all_results_of_selected_exercises = $this->database_manager->get_exercises_results_by_id($selected_exercises_ids);
      $flat_results = array_merge(...array_values($all_results_of_selected_exercises));
      $all_user_id_from_results = array_column($flat_results, "user_id");
      $unique_user_ids_from_result = array_unique($all_user_id_from_results);
      if ( empty( $unique_user_ids_from_result ) ) {
          return null;
      }
      $names_by_id = $this->get_report_user_names($unique_user_ids_from_result);
      // Add headers
      $sheet->setCellValue( 'A1', '' );
      $user_row_map = [];
      $row = 2;
      foreach($names_by_id as $user_id => $display_name){
          $this->write_text_cell($sheet, 'A'.strval($row), $display_name);
          $user_row_map[$user_id] = $row;
          $row++;
      }
      $col = 2; // Start on col B
      foreach ( $all_results_of_selected_exercises as $exercise_id => $results ) {
          $exercise = $selected_exercises[$exercise_id];
          if($results == []) continue;
          $cell_value = (empty($exercise['exercise_description']) ? $exercise['exercise_name'] : $exercise['exercise_description']);
          $col_letter = Coordinate::stringFromColumnIndex($col);
          $this->write_text_cell($sheet, $col_letter.'1', $cell_value);
          $this->write_result_column($sheet, $col_letter, $results, $user_row_map);
          $col++;
      }

      return $spreadsheet;
  }

  public function write_result_column(
      Worksheet $sheet,
      string $column_letter,
      array $results,
      array $user_row_map
  ): void {
      $seen_users = [];
      foreach ($results as $result) {
          $user_id = (int) $result['user_id'];
          if (isset($seen_users[$user_id])) {
              continue;
          }
          $seen_users[$user_id] = true;
          $this->write_text_cell(
              $sheet,
              $column_letter . $user_row_map[$user_id],
              $result['result']
          );
      }
  }

  public function get_report_user_names(array $user_ids): array
  {
      $user_ids = array_values(array_unique(array_map('intval', $user_ids)));
      if ($user_ids === []) {
          return [];
      }

      $users = get_users([
          'include' => $user_ids,
          'fields' => ['ID', 'display_name'],
      ]);
      $names_by_id = array_column($users, 'display_name', 'ID');
      foreach ($user_ids as $user_id) {
          if (!isset($names_by_id[$user_id])) {
              $names_by_id[$user_id] = 'user deleted';
          }
      }

      return $names_by_id;
  }

  public function write_text_cell(Worksheet $sheet, string $coordinate, mixed $value): void
  {
      $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
  }
}

