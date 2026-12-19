<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
require_once __DIR__ . '/../backend/app/Models/recommendation.php';
require_once __DIR__ . '/../backend/app/Models/recommender.php';
$user = requireLogin(); requireFeature('posting');
$postMessage = ''; $caption = (string) ($_POST['caption'] ?? ''); $genre = normalizeGenre((string) ($_POST['genre'] ?? inferGenre($caption))); $linkInput = trim((string) ($_POST['link_url'] ?? ''));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $caption = trim($caption); $upload = $_FILES['media'] ?? null; $savedPath = null;
    try {
        if (!verifyCsrf($_POST['csrf'] ?? null)) throw new RuntimeException('Invalid request.');
        if (strlen($caption) > 5000) throw new RuntimeException('Posts must be 5000 characters or fewer.');
        $hasUpload = $upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$hasUpload && $caption === '' && $linkInput === '') throw new RuntimeException('Write something or add an attachment before posting.');
        $linkUrl = null; $linkTitle = null; $linkDomain = null;
        if ($linkInput !== '') {
            $linkUrl = normalizeExternalUrl($linkInput);
            if ($linkUrl === null) throw new RuntimeException('Links must be valid HTTP or HTTPS URLs without embedded credentials.');
            $linkDomain = strtolower((string) parse_url($linkUrl, PHP_URL_HOST));
            $linkTitle = $linkDomain;
        }
        $mediaType = $mediaMime = $mediaAlt = null; $mediaSize = null;
        if ($hasUpload) {
            requireFeature('media_uploads');
            $errors = [UPLOAD_ERR_INI_SIZE=>'The upload is larger than the server limit.', UPLOAD_ERR_FORM_SIZE=>'The upload is too large.', UPLOAD_ERR_PARTIAL=>'The upload was interrupted.', UPLOAD_ERR_NO_TMP_DIR=>'The server temporary folder is missing.', UPLOAD_ERR_CANT_WRITE=>'The server could not save the upload.', UPLOAD_ERR_EXTENSION=>'The upload was blocked by a server extension.'];
            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException($errors[$upload['error']] ?? 'The upload could not be processed.');
            $mediaSize = (int) $upload['size']; $fileInfo = finfo_open(FILEINFO_MIME_TYPE); $mime = $fileInfo ? finfo_file($fileInfo, $upload['tmp_name']) : false; if ($fileInfo) finfo_close($fileInfo);
            $imageMimes = ['image/jpeg'=>['.jpg',5*1024*1024], 'image/png'=>['.png',5*1024*1024], 'image/gif'=>['.gif',5*1024*1024], 'image/webp'=>['.webp',5*1024*1024]];
            $videoMimes = ['video/mp4'=>['.mp4',25*1024*1024], 'video/webm'=>['.webm',25*1024*1024]];
            if (isset($imageMimes[$mime])) { if ($mediaSize > $imageMimes[$mime][1] || @getimagesize($upload['tmp_name']) === false) throw new RuntimeException('Images must be valid JPG, PNG, GIF, or WebP files up to 5 MB.'); $mediaType='image'; $extension=$imageMimes[$mime][0]; $mediaAlt=trim((string)($_POST['media_alt']??'')); if(strlen($mediaAlt)>255) throw new RuntimeException('Alt text must be 255 characters or fewer.'); }
            elseif (isset($videoMimes[$mime])) { if ($mediaSize > $videoMimes[$mime][1]) throw new RuntimeException('Videos must be MP4 or WebM files up to 25 MB.'); $mediaType='video'; $extension=$videoMimes[$mime][0]; }
            else throw new RuntimeException('Use a valid JPG, PNG, GIF, WebP, MP4, or WebM file.');
            $directory=__DIR__.'/../uploads/posts/'.date('Y/m'); if(!is_dir($directory)&&!mkdir($directory,0755,true)) throw new RuntimeException('The upload folder could not be created.'); $filename=bin2hex(random_bytes(16)).$extension; $target=$directory.'/'.$filename; if(!move_uploaded_file($upload['tmp_name'],$target)) throw new RuntimeException('The upload could not be saved.'); $savedPath='uploads/posts/'.date('Y/m').'/'.$filename;
        }
        $db=getDB(); $db->beginTransaction(); $insert=$db->prepare('INSERT INTO posts (user_id, content, genre, media_url, media_type, media_mime, media_size, media_alt, link_url, link_title, link_domain) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'); $insert->execute([$user['id'], $caption !== '' ? $caption : null, $genre, $savedPath, $mediaType, $mediaMime ?: ($mime ?? null), $mediaSize, $mediaAlt, $linkUrl, $linkTitle, $linkDomain]); $postId=(int)$db->lastInsertId(); storePostTopics($postId, extractTopics($caption . ' ' . $linkDomain)); updateInterest((int)$user['id'], extractTopics($caption . ' ' . $linkDomain), 2); $db->commit(); try { indexPost($postId); updatePersona((int)$user['id'], $postId, 2); } catch (Throwable $recommendationError) { error_log('Recommendation post hook: ' . $recommendationError->getMessage()); } redirect('index.php');
    } catch (Throwable $error) { if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack(); if ($savedPath) cleanupPostMedia($savedPath); $postMessage=$error->getMessage(); }
}
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="assets/css/tokens.css"><link rel="stylesheet" href="assets/css/base.css"><link rel="stylesheet" href="assets/css/components.css"><link rel="stylesheet" href="assets/css/layout.css"><link rel="stylesheet" href="assets/css/media-posts.css">
  <title>Add post · The Social Club</title>
</head>
<body>
  <div class="app-shell"><?php require __DIR__ . '/../backend/app/Views/partials/nav.php'; ?>
    <main class="app-main"><div class="app-main__content"><section class="page-panel" aria-labelledby="page-title">
      <h1 class="page-panel__title" id="page-title">Add post</h1>
      <form class="page-form post-composer" id="new-post-form" method="post" action="newPost.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
        <label class="field">Caption<textarea name="caption" rows="6" maxlength="5000" placeholder="What's happening?"><?= e($caption) ?></textarea></label>
        <label class="field">Post label<select name="genre">
          <option value="explore"<?= $genre === 'explore' ? ' selected' : '' ?>>Explore</option>
          <?php foreach (availableGenres() as $value => $label): ?><option value="<?= e($value) ?>"<?= $genre === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select><span class="field-help">Choose a label to help people understand what your post is about.</span></label>
        <label class="field">Link (optional)<input type="url" name="link_url" value="<?= e($linkInput) ?>" maxlength="2048" placeholder="https://example.com/article"></label>
        <div class="attachment-choice"><label class="chip">Add media<input type="file" name="media" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm"></label></div>
        <label class="field media-alt-field" hidden>Image alt text<input name="media_alt" maxlength="255"></label>
        <p class="media-preview" id="media-preview" aria-live="polite"></p>
        <p class="message" role="alert"><?= e($postMessage) ?></p>
        <div class="page-form__actions"><span class="form-helper">Your feed learns from what you post and engage with.</span><button class="btn" type="submit">Post</button></div>
      </form>
    </section></div></main>
  </div>
  <script src="theme.js"></script><script src="newPost.js"></script>
</body>
</html>
