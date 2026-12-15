<?php
if (!defined('ABSPATH'))
    exit;

if (!class_exists('OsCourseEnrolmentModel')):

    class OsCourseEnrolmentModel extends OsModel
    {
        public $id,
        $course_id,
        $customer_id,
        $order_id,
        $status,
        $enrolled_at;

        function __construct($id = false)
        {
            parent::__construct();
            $this->table_name = LATEPOINT_TABLE_COURSE_ENROLMENTS;

            if ($id) {
                $this->load_by_id($id);
            }
        }

        protected function before_save()
        {
            if (empty($this->enrolled_at)) {
                $this->enrolled_at = current_time('mysql');
            }
        }

        protected function properties_to_validate()
        {
            return [
                'course_id' => ['presence'],
                'customer_id' => ['presence'],
            ];
        }

        protected function allowed_params($role = 'admin')
        {
            return [
                'id',
                'course_id',
                'customer_id',
                'order_id',
                'status',
                'enrolled_at',
            ];
        }

        protected function params_to_save($role = 'admin')
        {
            return [
                'id',
                'course_id',
                'customer_id',
                'order_id',
                'status',
                'enrolled_at',
            ];
        }
    }

endif;
