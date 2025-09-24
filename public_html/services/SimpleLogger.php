<?php

class SimpleLogger {
    private $file;

    public function __construct($file) {
        $this->file = $file;
    }

    public function info($msg) {
        $this->write('INFO', $msg);
    }

    public function warn($msg) {
        $this->write('WARN', $msg);
    }

    public function error($msg) {
        $this->write('ERROR', ' ' . $msg);
    }

    private function write($lvl, $msg) {
        // Sửa lỗi cú pháp và định dạng trong hàm sprintf từ tài liệu gốc
        $line = sprintf("%s [%s] %s\n", date('c'), $lvl, $msg);
        @file_put_contents($this->file, $line, FILE_APPEND | LOCK_EX);
    }
}