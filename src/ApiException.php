<?php
namespace XkdPcp;

/** 业务异常：携带 HTTP 状态码与错误码（与 Node 版错误码一致） */
final class ApiException extends \RuntimeException {
    public int $status;

    public function __construct(string $code, int $status = 400) {
        parent::__construct($code);
        $this->status = $status;
    }
}