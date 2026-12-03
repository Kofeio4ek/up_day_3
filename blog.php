<?php
// Мини-блог (ООП: наследование, композиция, трейт, интерфейс).
// Весь проект — один файл. Данные хранятся в blog.json рядом с файлом.

// ---------------------------------------------------------
// Шаг 1: трейт и интерфейс
// ---------------------------------------------------------
// Трейт: "у объекта есть дата создания". Подключим и к Post, и к Comment.
trait Timestampable {
    public $createdAt;

    public function initTimestamp() {
        $this->createdAt = date("d.m.Y H:i");
    }
}

// Контракт: всё, что выводится на странице, обязано иметь render()
// Необязательные параметры нужны для анонса поста (самостоятельная работа 3)
interface Renderable {
    public function render($full = true, $extra = "");
}

// ---------------------------------------------------------
// Шаг 2: пользователи
// ---------------------------------------------------------
class User {
    public $name;

    public function __construct($name) {
        $this->name = trim($name) !== "" ? trim($name) : "Гость";
    }

    public function getRole() { return "Автор"; }
    public function canDelete() { return false; }
}

class Admin extends User {
    public function getRole() { return "Администратор"; }
    public function canDelete() { return true; }
}

// ---------------------------------------------------------
// Шаг 3: комментарий
// ---------------------------------------------------------
class Comment implements Renderable {
    use Timestampable;

    public $author;
    public $text;

    public function __construct($author, $text) {
        $this->author = $author;
        $this->text   = $text;
        $this->initTimestamp();
    }

    public function render($full = true, $extra = "") {
        $a = htmlspecialchars($this->author);
        $t = nl2br(htmlspecialchars($this->text));
        return "<div class='comment'><b>$a</b> "
             . "<small>({$this->createdAt})</small><br>$t</div>";
    }
}

// ---------------------------------------------------------
// Шаг 4: пост (композиция: пост содержит комментарии)
// ---------------------------------------------------------
class Post implements Renderable {
    use Timestampable;

    const EXCERPT_LENGTH = 120;

    public $id;
    public $author;
    public $title;
    public $text;
    public $likes = 0;          // самостоятельная работа 1: лайки
    private $comments = [];     // массив объектов Comment

    public function __construct($id, $author, $title, $text) {
        $this->id     = $id;
        $this->author = $author;
        $this->title  = $title;
        $this->text   = $text;
        $this->initTimestamp();
    }

    public function like() {
        $this->likes++;
    }

    public function addComment(Comment $c) {
        $this->comments[] = $c;
    }

    public function getComments() {
        return $this->comments;
    }

    public function commentsCount() {
        return count($this->comments);
    }

    // $full = true  — пост целиком (страница поста);
    // $full = false — анонс: первые 120 символов + «Читать далее» (список постов).
    // $extra — дополнительные параметры адреса (например, "&role=admin"), чтобы не терять роль.
    public function render($full = true, $extra = "") {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        $href = htmlspecialchars("?post=" . $this->id . $extra);

        if ($full) {
            $x = nl2br(htmlspecialchars($this->text));
            $titleHtml = $t;
        } else {
            $short = mb_strlen($this->text) > self::EXCERPT_LENGTH
                ? mb_substr($this->text, 0, self::EXCERPT_LENGTH) . "…"
                : $this->text;
            $x = nl2br(htmlspecialchars($short));
            $titleHtml = "<a href='$href'>$t</a>";
        }

        $html  = "<div class='post'><h2>$titleHtml</h2>";
        $html .= "<small>$a • {$this->createdAt} • "
               . "комментариев: {$this->commentsCount()}</small>";
        $html .= "<p>$x</p>";
        if (!$full) {
            $html .= "<a href='$href'>Читать далее</a>";
        }
        $html .= "</div>";
        return $html;
    }
}

// ---------------------------------------------------------
// Шаг 5: блог
// ---------------------------------------------------------
class Blog {
    private $posts = [];
    private $file = __DIR__ . "/blog.json";

    public function addPost(Post $p) {
        // новые посты — в начало списка
        array_unshift($this->posts, $p);
    }

    public function all() { return $this->posts; }

    public function nextId() {
        $max = 0;
        foreach ($this->posts as $p) {
            if ($p->id > $max) $max = $p->id;
        }
        return $max + 1;
    }

    public function findPost($id) {
        foreach ($this->posts as $p) {
            if ($p->id === $id) return $p;
        }
        return null;
    }

    public function removePost($id) {
        $this->posts = array_values(array_filter(
            $this->posts, fn($p) => $p->id !== $id
        ));
    }

    public function save() {
        $data = [];
        foreach ($this->posts as $p) {
            $comments = [];
            foreach ($p->getComments() as $c) {
                $comments[] = ["author" => $c->author, "text" => $c->text,
                                "createdAt" => $c->createdAt];
            }
            $data[] = ["id" => $p->id, "author" => $p->author,
                        "title" => $p->title, "text" => $p->text,
                        "createdAt" => $p->createdAt, "likes" => $p->likes,
                        "comments" => $comments];
        }
        file_put_contents($this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $p = new Post($a["id"], $a["author"], $a["title"], $a["text"]);
            $p->createdAt = $a["createdAt"];   // восстанавливаем дату
            $p->likes     = $a["likes"] ?? 0;  // восстанавливаем лайки
            foreach ($a["comments"] ?? [] as $ca) {
                $c = new Comment($ca["author"], $ca["text"]);
                $c->createdAt = $ca["createdAt"];
                $p->addComment($c);
            }
            $this->posts[] = $p;
        }
    }
}

// ---------------------------------------------------------
// Шаг 6: обработчики форм
// ---------------------------------------------------------
$blog = new Blog();
$blog->load();

// "вход": роль выбирается через адрес (?role=admin) — заменяет настоящую авторизацию
$isAdmin = ($_GET["role"] ?? "") === "admin";
$user = $isAdmin ? new Admin("Админ") : new User("Автор");

// текущая страница и параметры, которые не должны теряться (роль, открытый пост)
$self = basename(parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH));
if ($self === "") $self = "./";

$postId = isset($_GET["post"]) ? (int)$_GET["post"] : 0;

// адрес с нужными параметрами; $extra — дополнительные (like, delete и т. п.)
function pageUrl($self, $isAdmin, $postId, $withPost = true, $extra = []) {
    $params = [];
    if ($isAdmin)                $params["role"] = "admin";
    if ($withPost && $postId > 0) $params["post"] = $postId;
    $params = array_merge($params, $extra);
    return $self . ($params ? "?" . http_build_query($params) : "");
}

// кем подписать новый пост/комментарий: имя из формы + роль текущего пользователя
function makeActor($isAdmin) {
    $name = $_POST["name"] ?? "";
    return $isAdmin ? new Admin($name) : new User($name);
}

// новый пост
if (isset($_POST["title"], $_POST["text"])) {
    if (trim($_POST["title"]) !== "" && trim($_POST["text"]) !== "") {
        $actor = makeActor($isAdmin);
        $blog->addPost(new Post($blog->nextId(), $actor->name,
                              trim($_POST["title"]), trim($_POST["text"])));
        $blog->save();
    }
    header("Location: " . pageUrl($self, $isAdmin, $postId, false)); exit;
}

// новый комментарий к посту
if (isset($_POST["comment_text"], $_POST["post_id"])) {
    $post = $blog->findPost((int)$_POST["post_id"]);
    if ($post && trim($_POST["comment_text"]) !== "") {
        $actor = makeActor($isAdmin);
        $post->addComment(new Comment($actor->name, trim($_POST["comment_text"])));
        $blog->save();
    }
    header("Location: " . pageUrl($self, $isAdmin, $postId)); exit;
}

// лайк (ссылка ?like=ID)
if (isset($_GET["like"])) {
    $post = $blog->findPost((int)$_GET["like"]);
    if ($post) {
        $post->like();
        $blog->save();
    }
    header("Location: " . pageUrl($self, $isAdmin, $postId)); exit;
}

// удаление поста — ТОЛЬКО администратор (проверка прав на сервере)
if (isset($_GET["delete"]) && $user->canDelete()) {
    $blog->removePost((int)$_GET["delete"]);
    $blog->save();
    header("Location: " . pageUrl($self, $isAdmin, $postId, false)); exit;
}

// какие посты показывать: один (страница поста) или все (список с анонсами)
$single = $postId > 0 ? $blog->findPost($postId) : null;
$posts  = $single ? [$single] : $blog->all();
$notFound = $postId > 0 && !$single;
$roleExtra = $isAdmin ? "&role=admin" : "";
?>
<!DOCTYPE html>
<html lang="ru"><head>
  <meta charset="UTF-8"><title>Мини-блог</title>
  <style>
    body { font-family: sans-serif; max-width: 700px; margin: 30px auto; }
    .post { border: 1px solid #ddd; border-radius: 10px; padding: 12px 18px; margin: 14px 0; }
    .comment { background: #f6f0e7; border-radius: 8px; padding: 8px 12px; margin: 6px 0; }
    form { background: #fbeee0; padding: 12px; border-radius: 8px; margin: 10px 0; }
    textarea, input[type=text] { width: 95%; margin: 4px 0; }
    a { color: #b45309; text-decoration: none; }
    .actions { margin-bottom: 18px; }
  </style>
</head><body>
  <h1>Мини-блог</h1>
  <p>Вы вошли как: <b><?= htmlspecialchars($user->name) ?></b> (<?= $user->getRole() ?>)
    | <a href="<?= htmlspecialchars($self . "?role=admin") ?>">войти как админ</a>
    | <a href="<?= htmlspecialchars($self) ?>">войти как автор</a></p>

  <?php if ($single): ?>
    <p><a href="<?= htmlspecialchars(pageUrl($self, $isAdmin, $postId, false)) ?>">← Все посты</a></p>
  <?php else: ?>
    <?php if ($notFound): ?>
      <p><b>Такого поста нет.</b> Показаны все посты.</p>
    <?php endif; ?>
    <form method="post" action="<?= htmlspecialchars(pageUrl($self, $isAdmin, $postId, false)) ?>">
      <b>Новый пост</b><br>
      <input type="text" name="name" placeholder="Ваше имя"><br>
      <input type="text" name="title" placeholder="Заголовок" required><br>
      <textarea name="text" rows="3" placeholder="Текст поста" required></textarea><br>
      <button>Опубликовать</button>
    </form>
  <?php endif; ?>

  <?php foreach ($posts as $post): ?>
    <?= $post->render((bool)$single, $roleExtra) ?>

    <div class="actions">
      <a href="<?= htmlspecialchars(pageUrl($self, $isAdmin, $postId, true, ["like" => $post->id])) ?>">❤ <?= $post->likes ?></a>
      <?php if ($user->canDelete()): ?>
        &nbsp;|&nbsp;
        <a href="<?= htmlspecialchars(pageUrl($self, $isAdmin, $postId, false, ["delete" => $post->id])) ?>">🗑 Удалить пост</a>
      <?php endif; ?>
    </div>

    <?php if ($single): ?>
      <?php foreach ($post->getComments() as $c): ?>
        <?= $c->render() ?>
      <?php endforeach; ?>

      <form method="post" action="<?= htmlspecialchars(pageUrl($self, $isAdmin, $postId)) ?>">
        <input type="hidden" name="post_id" value="<?= $post->id ?>">
        <input type="text" name="name" placeholder="Ваше имя"><br>
        <input type="text" name="comment_text" placeholder="Ваш комментарий..." required>
        <button>Отправить</button>
      </form>
    <?php endif; ?>
  <?php endforeach; ?>
</body></html>
