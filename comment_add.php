<?php
/** Eski anonim yorum endpointi: tüm istemciler post.php / api/add_comment.php kullanır. */
http_response_code(410);
header('Content-Type: text/plain; charset=utf-8');
echo 'Bu eski yorum adresi kullanılmıyor. Yazı sayfasındaki yorum formunu kullanın.';
