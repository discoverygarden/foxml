<?php

namespace Drupal\foxml;

use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Drupal\file\FileRepositoryInterface;
use Drupal\foxml\StreamWrapper\FoxmlInterface;
use Drupal\system\FileDownloadController as UpstreamFileDownloadController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\Request;

/**
 * Extended file download controller.
 */
class FileDownloadController extends UpstreamFileDownloadController {

  /**
   * Constructor.
   */
  public function __construct(
    StreamWrapperManagerInterface $streamWrapperManager,
    protected readonly FileRepositoryInterface $fileRepository,
  ) {
    parent::__construct($streamWrapperManager);
  }

  /**
   * {@inheritDoc}
   */
  public function download(Request $request, $scheme = 'private') {
    // Parent handles access control on the `foxml://` URI.
    $response = parent::download($request, $scheme);

    if (!$response instanceof BinaryFileResponse) {
      return $response;
    }

    $file = $response->getFile();
    $path = $file->getPathname();
    if (!($wrapper = $this->streamWrapperManager->getViaUri($path))) {
      return $response;
    }

    assert($wrapper instanceof FoxmlInterface);
    if (($unwrapped = $wrapper->unwrap())) {
      $response->setFile($unwrapped);
      if ($file_entity = $this->fileRepository->loadByUri($path)) {
        $response->headers->set('x-discoverygarden-file-id', $file_entity->id());
        // Provide a real filename for downloads; otherwise, agents derive one
        // from the (possibly redirected) storage path.
        if ($request->query->has('download') && !$response->headers->has('Content-Disposition')) {
          $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $file_entity->getFilename(),
            // Fallback for non-ASCII names.
            preg_replace('#[^\x20-\x7e]|[%\\\\/]#', '_', $file_entity->getFilename()),
          ));
        }
      }
    }
    return $response;
  }

}
