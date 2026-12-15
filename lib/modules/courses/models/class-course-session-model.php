<?php
if (!defined('ABSPATH'))
    exit;

if (!class_exists('OsCourseSessionModel')):

    class OsCourseSessionModel extends OsModel
    {
        public $id,
        $course_id,
        $session_date,
        $start_time,
        $duration,
        $status,
        $notes;

        function __construct($id = false)
        {
            parent::__construct();
            $this->table_name = LATEPOINT_TABLE_COURSE_SESSIONS;

            if ($id) {
                $this->load_by_id($id);
            }
        }

        /**
         * Get formatted date
         */
        public function get_formatted_date()
        {
            if (!empty($this->session_date)) {
                return date_i18n(get_option('date_format'), strtotime($this->session_date));
            }
            return '—';
        }

        /**
         * Get formatted time (start_time is minutes from midnight)
         */
        public function get_formatted_time()
        {
            $hours = floor($this->start_time / 60);
            $minutes = $this->start_time % 60;
            return sprintf('%02d:%02d', $hours, $minutes);
        }

        /**
         * Get day of week
         */
        public function get_day_name()
        {
            if (!empty($this->session_date)) {
                return date_i18n('l', strtotime($this->session_date));
            }
            return '';
        }

        /**
         * Whitelist params for mass assignment via set_data()
         */
        protected function allowed_params($role = 'admin')
        {
            return [
                'id',
                'course_id',
                'session_date',
                'start_time',
                'duration',
                'status',
                'notes',
            ];
        }

        protected function params_to_save($role = 'admin')
        {
            return [
                'id',
                'course_id',
                'session_date',
                'start_time',
                'duration',
                'status',
                'notes',
            ];
        }

        protected function properties_to_validate()
        {
            return [
                'course_id' => ['presence'],
                'session_date' => ['presence'],
                'start_time' => ['presence'],
            ];
        }
    }

endif;
