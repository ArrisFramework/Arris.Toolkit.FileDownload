<?php

namespace Arris\Toolkit;

use InvalidArgumentException;
use RuntimeException;

class FileDownload implements FileDownloadInterface
{
    /**
     * The pointer to the file to download
     *
     * @var resource
     */
    private $filePointer;

    /**
     * @var string
     */
    private string $fileName;

    /**
     * Constructs a new file download
     *
     * @param resource $filePointer
     *
     * @throws InvalidArgumentException
     */
    public function __construct($filePointer, string $filePath)
    {
        if (!\is_resource($filePointer)) {
            throw new InvalidArgumentException("You must pass a file pointer to the constructor");
        }

        $this->filePointer = $filePointer;
        $this->fileName = \pathinfo($filePath, PATHINFO_BASENAME);
    }

    public function sendDownload(string $filename = '', bool $forceDownload = true, bool $exit = true): void
    {
        if (\headers_sent()) {
            throw new RuntimeException("Cannot send file to the browser, since the headers were already sent.");
        }

        if ($filename === '') {
            $filename = $this->fileName;
        }
        if ($filename === '') {
            $filename = 'download';
        }

        if (!@\rewind($this->filePointer)) {
            throw new RuntimeException("Cannot rewind file pointer");
        }

        \header("Pragma: public");
        \header("Expires: 0");
        \header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        \header("Cache-Control: private", false);
        \header("Content-Type: {$this->getMimeType($filename)}");
        \header("X-Content-Type-Options: nosniff");

        $disposition = $forceDownload ? "attachment" : "inline";
        $filenameFallback = \preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename);
        if ($filenameFallback === null) {
            $filenameFallback = 'download';
        }
        \header("Content-Disposition: {$disposition}; filename=\"{$filenameFallback}\"; filename*=UTF-8''" . \rawurlencode($filename));

        \header("Content-Transfer-Encoding: binary");
        \header("Content-Length: {$this->getFileSize()}");

        if (\ob_get_level() > 0) {
            \ob_clean();
        }

        // @phpstan-ignore identical.alwaysFalse (fpassthru() returns false on failure)
        if (@\fpassthru($this->filePointer) === false) {
            throw new RuntimeException("Cannot send file content");
        }

        if ($exit) {
            exit;
        }
    }

    /**
     * Returns the mime type of a file name
     *
     * @param string $fileName
     *
     * @return string
     */
    private function getMimeType(string $fileName): string
    {
        $fileExtension = \pathinfo($fileName, PATHINFO_EXTENSION);

        $mimeType = MimeTypes::fromExtension( $fileExtension );

        return ($mimeType === MimeTypes::UNKNOWN_MIME_TYPE) ? "application/octet-stream" : $mimeType;
    }

    /**
     * Returns the file size of the file
     *
     * @return int
     */
    public function getFileSize(): int
    {
        $stat = \fstat($this->filePointer);
        if ($stat === false) {
            throw new RuntimeException("Get File size error");
        }

        return $stat['size'];
    }

    public static function createFromFilePath(string $filePath): FileDownloadInterface
    {
        if (!\is_file($filePath)) {
            throw new InvalidArgumentException("File does not exist");
        } else if (!\is_readable($filePath)) {
            throw new InvalidArgumentException("File to download is not readable");
        }

        $filePointer = @\fopen($filePath, "rb");
        if ($filePointer === false) {
            throw new InvalidArgumentException("Cannot open file for reading");
        }

        return new static($filePointer, $filePath);
    }

    public static function createFromString(string $content): FileDownloadInterface
    {
        $file = \tmpfile();
        if ($file === false) {
            throw new RuntimeException("Cannot create temporary file");
        }

        $written = \fwrite($file, $content);
        if ($written === false || $written !== \strlen($content)) {
            \fclose($file);
            throw new RuntimeException("Cannot write content to temporary file");
        }

        return new static($file, '');
    }

    public static function createFromResource($fileResource): FileDownloadInterface
    {
        if (!\is_resource($fileResource) || \get_resource_type($fileResource) !== 'stream') {
            throw new InvalidArgumentException("You must pass a file pointer to the factory method");
        }

        $meta_data = \stream_get_meta_data($fileResource);
        $filename = $meta_data["uri"] ?? '';

        return new static($fileResource, $filename);
    }

    /**
     * Closes the underlying file pointer, releasing temporary files created by createFromString()
     */
    public function __destruct()
    {
        if (\is_resource($this->filePointer)) {
            \fclose($this->filePointer);
        }
    }

}

# -eof-
