<?php
if (!defined('ABSPATH'))
    exit;

if (!class_exists('OsCourseModel')):

    class OsCourseModel extends OsModel
    {
        public $id,
        $title,
        $description,
        $service_id,
        $agent_id,
        $location_id,
        $location_type,
        $max_attendees,
        $pricing_type,
        $price,
        $meeting_url,
        $materials,
        $status,
        $created_at,
        $updated_at;

        function __construct($id = false)
        {
            parent::__construct();
            $this->table_name = LATEPOINT_TABLE_COURSES;
            $this->nice_names = [
                'title' => __('Title', 'latepoint-plus'),
                'service_id' => __('Service', 'latepoint-plus'),
            ];

            if ($id) {
                $this->load_by_id($id);
            }
        }

        /**
         * Whitelist params that can be mass-assigned via set_data().
         * Without this, set_data() does nothing and validation fails.
         */
        protected function allowed_params($role = 'admin')
        {
            return [
                'id',
                'title',
                'description',
                'service_id',
                'agent_id',
                'location_id',
                'location_type',
                'max_attendees',
                'pricing_type',
                'price',
                'meeting_url',
                'materials',
                'status',
            ];
        }

        protected function params_to_save($role = 'admin')
        {
            return [
                'id',
                'title',
                'description',
                'service_id',
                'agent_id',
                'location_id',
                'location_type',
                'max_attendees',
                'pricing_type',
                'price',
                'meeting_url',
                'materials',
                'status',
            ];
        }

        public static function get_statuses()
        {
            return [
                'draft' => __('Draft', 'latepoint-plus'),
                'published' => __('Published', 'latepoint-plus'),
                'archived' => __('Archived', 'latepoint-plus'),
            ];
        }

        public static function get_pricing_types()
        {
            return [
                'fixed' => __('Fixed Price', 'latepoint-plus'),
                'per_session' => __('Per Session (sessions × service price)', 'latepoint-plus'),
            ];
        }

        public function get_nice_status()
        {
            $statuses = self::get_statuses();
            return isset($statuses[$this->status]) ? $statuses[$this->status] : $this->status;
        }

        public function get_status_class()
        {
            $map = [
                'draft' => '',
                'published' => 'os-column-status-active',
                'archived' => 'os-column-status-disabled',
            ];
            return isset($map[$this->status]) ? $map[$this->status] : '';
        }

        /**
         * Calculate the course price.
         * - Fixed: returns the stored price.
         * - Per Session: returns session_count × service charge_amount.
         */
        public function get_calculated_price()
        {
            if ($this->pricing_type === 'per_session') {
                $session_count = $this->get_session_count();
                $service_price = 0;
                if ($this->service_id && class_exists('OsServiceModel')) {
                    $service = new OsServiceModel($this->service_id);
                    $service_price = floatval($service->charge_amount ?? 0);
                }
                return $session_count * $service_price;
            }
            return floatval($this->price ?? 0);
        }

        /**
         * Get formatted price for display
         */
        public function get_formatted_price()
        {
            $amount = $this->get_calculated_price();
            if (class_exists('OsMoneyHelper')) {
                return OsMoneyHelper::format_price($amount);
            }
            return number_format($amount, 2);
        }

        /**
         * Get sessions for this course
         */
        public function get_sessions()
        {
            $session = new OsCourseSessionModel();
            return $session->where(['course_id' => $this->id])->order_by('session_date ASC, start_time ASC')->get_results_as_models();
        }

        /**
         * Get session count
         */
        public function get_session_count()
        {
            $session = new OsCourseSessionModel();
            return $session->where(['course_id' => $this->id])->count();
        }

        /**
         * Get enrolment count
         */
        public function get_enrolment_count()
        {
            $enrolment = new OsCourseEnrolmentModel();
            return $enrolment->where(['course_id' => $this->id, 'status' => 'enrolled'])->count();
        }

        /**
         * Get service name
         */
        public function get_service_name()
        {
            if ($this->service_id && class_exists('OsServiceModel')) {
                $service = new OsServiceModel($this->service_id);
                return $service->name ?? '—';
            }
            return '—';
        }

        /**
         * Get materials as array
         */
        public function get_materials_array()
        {
            if (empty($this->materials))
                return [];
            $decoded = json_decode($this->materials, true);
            return is_array($decoded) ? $decoded : [];
        }

        protected function properties_to_validate()
        {
            $validations = [
                'title' => ['presence'],
                'service_id' => ['presence'],
            ];
            return $validations;
        }

        protected function before_save()
        {
            if (empty($this->status)) {
                $this->status = 'draft';
            }
            if (empty($this->pricing_type)) {
                $this->pricing_type = 'fixed';
            }
            if (empty($this->location_type)) {
                $this->location_type = 'online';
            }
            if (empty($this->created_at)) {
                $this->created_at = current_time('mysql');
            }
            $this->updated_at = current_time('mysql');
        }
    }

endif;
