<?php
// Электронная библиотека (ООП: наследование, абстрактный класс, интерфейс).
// Весь проект — один файл. Данные хранятся в library.json рядом с файлом.

// ---------------------------------------------------------
// Шаг 3: интерфейс Renderable («контракт»: уметь рисовать карточку)
// Необязательные параметры нужны для ссылки «Выдать/Вернуть» (самостоятельная работа 2)
// ---------------------------------------------------------
interface Renderable {
    public function render($index = null, $qs = "");   // вернуть HTML-код карточки
}

// ---------------------------------------------------------
// Шаг 1: абстрактный класс MediaItem
// ---------------------------------------------------------
abstract class MediaItem {
    public $title;
    public $year;
    public $isBorrowed = false;   // выдано ли издание читателю

    public function __construct($title, $year) {
        $this->title = $title;
        $this->year  = (int)$year;
    }

    // каждый потомок обязан назвать свой тип ("Книга", "Журнал"...)
    abstract public function getType();

    // общая логика поиска: ищем подстроку в названии (без учёта регистра)
    public function matches($query) {
        return $query === ""
            || mb_stripos($this->title, $query) !== false;
    }

    // возраст издания — общий метод для всех потомков
    public function getAge() {
        return (int)date("Y") - $this->year;
    }

    // выдать / вернуть издание
    public function toggleBorrow() {
        $this->isBorrowed = !$this->isBorrowed;
    }

    // общие части карточки: класс (серый фон для выданных) и ссылка «Выдать/Вернуть»
    protected function cardClass() {
        return $this->isBorrowed ? "card-item borrowed" : "card-item";
    }

    protected function borrowHtml($index, $qs) {
        $html = "";
        if ($this->isBorrowed) {
            $html .= "<br><span class='badge'>на руках</span>";
        }
        if ($index !== null) {
            $label = $this->isBorrowed ? "Вернуть" : "Выдать";
            $href  = htmlspecialchars("?borrow=" . (int)$index . $qs);
            $html .= "<br><a href='$href'>$label</a>";
        }
        return $html;
    }
}

// ---------------------------------------------------------
// Шаги 2 и 3: наследники Book, Magazine (+ Dvd из самостоятельной работы)
// ---------------------------------------------------------
class Book extends MediaItem implements Renderable {
    public $author;

    public function __construct($title, $year, $author) {
        parent::__construct($title, $year);
        $this->author = $author;
    }

    public function getType() { return "Книга"; }

    public function matches($query) {
        // книга ищется ещё и по автору
        return parent::matches($query)
            || mb_stripos($this->author, $query) !== false;
    }

    public function render($index = null, $qs = "") {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        return "<div class='{$this->cardClass()}'><b>📕 $t</b><br>"
             . "{$this->getType()} • $a • {$this->year} г.<br>"
             . "<small>Возраст издания: {$this->getAge()} лет</small>"
             . $this->borrowHtml($index, $qs) . "</div>";
    }
}

class Magazine extends MediaItem implements Renderable {
    public $number;

    public function __construct($title, $year, $number) {
        parent::__construct($title, $year);
        $this->number = (int)$number;
    }

    public function getType() { return "Журнал"; }

    public function render($index = null, $qs = "") {
        $t = htmlspecialchars($this->title);
        return "<div class='{$this->cardClass()}'><b>📰 $t</b><br>"
             . "{$this->getType()} • №{$this->number} • {$this->year} г."
             . $this->borrowHtml($index, $qs) . "</div>";
    }
}

// Самостоятельная работа 1: новый тип издания
class Dvd extends MediaItem implements Renderable {
    public $duration;   // продолжительность, минут

    public function __construct($title, $year, $duration) {
        parent::__construct($title, $year);
        $this->duration = (int)$duration;
    }

    public function getType() { return "DVD"; }

    public function render($index = null, $qs = "") {
        $t = htmlspecialchars($this->title);
        return "<div class='{$this->cardClass()}'><b>🎬 $t</b><br>"
             . "{$this->getType()} • {$this->duration} мин • {$this->year} г."
             . $this->borrowHtml($index, $qs) . "</div>";
    }
}

// ---------------------------------------------------------
// Шаг 4: класс Library
// ---------------------------------------------------------
class Library {
    private $items = [];
    private $file = __DIR__ . "/library.json";

    public function add(MediaItem $item) {
        $this->items[] = $item;
    }

    // поиск: возвращает только подходящие издания.
    // Ключи массива = порядковые номера в общем списке (нужны для ссылки ?borrow=N),
    // поэтому используем uasort (сортировка с сохранением ключей).
    public function search($query, $sort = "") {
        $result = [];
        foreach ($this->items as $i => $item) {
            if ($item->matches(trim($query))) $result[$i] = $item;
        }
        if ($sort === "year") {
            uasort($result, fn($a, $b) => $a->year <=> $b->year);
        }
        return $result;
    }

    public function count() {
        return count($this->items);
    }

    // Самостоятельная работа 1: выдать / вернуть издание по номеру
    public function toggleBorrow($index) {
        if (!isset($this->items[$index])) return false;
        $this->items[$index]->toggleBorrow();
        return true;
    }

    // Самостоятельная работа 3: статистика по типам (через instanceof)
    public function stats() {
        $s = ["books" => 0, "magazines" => 0, "dvds" => 0];
        foreach ($this->items as $item) {
            if ($item instanceof Book)         $s["books"]++;
            elseif ($item instanceof Magazine) $s["magazines"]++;
            elseif ($item instanceof Dvd)      $s["dvds"]++;
        }
        return $s;
    }

    public function save() {
        $data = [];
        foreach ($this->items as $item) {
            $data[] = $this->itemToArray($item);
        }
        file_put_contents($this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            // по полю "type" понимаем, объект какого класса создать
            $item = null;
            if ($a["type"] === "book") {
                $item = new Book($a["title"], $a["year"], $a["author"]);
            } elseif ($a["type"] === "magazine") {
                $item = new Magazine($a["title"], $a["year"], $a["number"]);
            } elseif ($a["type"] === "dvd") {
                $item = new Dvd($a["title"], $a["year"], $a["duration"]);
            }
            if ($item) {
                $item->isBorrowed = !empty($a["borrowed"]);
                $this->items[] = $item;
            }
        }
    }

    private function itemToArray(MediaItem $item) {
        $base = ["title" => $item->title, "year" => $item->year,
                 "borrowed" => $item->isBorrowed];
        if ($item instanceof Book) {
            return ["type" => "book", "author" => $item->author] + $base;
        }
        if ($item instanceof Dvd) {
            return ["type" => "dvd", "duration" => $item->duration] + $base;
        }
        return ["type" => "magazine", "number" => $item->number] + $base;
    }
}

// ---------------------------------------------------------
// Шаг 5: обработка форм
// ---------------------------------------------------------
$lib = new Library();
$lib->load();

// текущая страница и параметры поиска/сортировки, которые сохраняем между действиями
$self  = basename(parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH));
if ($self === "") $self = "./";

$query = $_GET["q"] ?? "";
$sort  = ($_GET["sort"] ?? "") === "year" ? "year" : "";

$keep = [];
if (trim($query) !== "") $keep["q"] = $query;
if ($sort !== "")        $keep["sort"] = $sort;
$qs   = $keep ? "&" . http_build_query($keep) : "";                 // для ссылок «&q=...»
$back = $self . ($keep ? "?" . http_build_query($keep) : "");       // адрес для редиректа

// добавление издания
if (isset($_POST["title"], $_POST["year"], $_POST["kind"])) {
    $title = trim($_POST["title"]);
    $year  = (int)$_POST["year"];

    if ($title !== "" && $year > 1400 && $year <= (int)date("Y")) {
        if ($_POST["kind"] === "book") {
            $lib->add(new Book($title, $year, trim($_POST["author"] ?? "")));
        } elseif ($_POST["kind"] === "dvd") {
            $lib->add(new Dvd($title, $year, (int)($_POST["duration"] ?? 0)));
        } else {
            $lib->add(new Magazine($title, $year, (int)($_POST["number"] ?? 0)));
        }
        $lib->save();
        header("Location: " . $back);
        exit;
    }
}

// выдача / возврат (ссылка ?borrow=N)
if (isset($_GET["borrow"])) {
    if ($lib->toggleBorrow((int)$_GET["borrow"])) {
        $lib->save();
    }
    header("Location: " . $back);
    exit;
}

// поиск (может быть пустым — тогда показываем всё) + сортировка
$found = $lib->search($query, $sort);
$stats = $lib->stats();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8"><title>Библиотека</title>
  <style>
    body { font-family: sans-serif; max-width: 700px; margin: 30px auto; }
    .card-item { border: 1px solid #ccc; border-radius: 8px;
                 padding: 10px 14px; margin: 8px 0; }
    .card-item.borrowed { background: #e3e3e3; color: #555; }
    .badge { background: #777; color: #fff; border-radius: 6px; padding: 1px 8px; font-size: 12px; }
    form { margin: 14px 0; padding: 12px; background: #eef2fb; border-radius: 8px; }
    a { color: #1d4ed8; text-decoration: none; }
    .stats { color: #444; }
  </style>
</head>
<body>
  <h1>Электронная библиотека</h1>

  <!-- Самостоятельная работа 3: статистика -->
  <p class="stats">Книг: <b><?= $stats["books"] ?></b>,
     журналов: <b><?= $stats["magazines"] ?></b>,
     DVD: <b><?= $stats["dvds"] ?></b></p>

  <form method="get">
    <input type="text" name="q" placeholder="Поиск по названию или автору..."
           value="<?= htmlspecialchars($query) ?>">
    <?php if ($sort !== ""): ?><input type="hidden" name="sort" value="year"><?php endif; ?>
    <button>Найти</button>
  </form>

  <form method="post" action="<?= htmlspecialchars($back) ?>">
    <b>Добавить издание:</b><br>
    <select name="kind">
      <option value="book">Книга</option>
      <option value="magazine">Журнал</option>
      <option value="dvd">DVD</option>
    </select>
    <input type="text" name="title" placeholder="Название" required>
    <input type="number" name="year" placeholder="Год" required>
    <input type="text" name="author" placeholder="Автор (для книги)">
    <input type="number" name="number" placeholder="Номер (для журнала)">
    <input type="number" name="duration" placeholder="Минут (для DVD)">
    <button>Добавить</button>
  </form>

  <p>Найдено изданий: <b><?= count($found) ?></b>
     (всего в библиотеке: <?= $lib->count() ?>)
     | Сортировка:
     <a href="<?= htmlspecialchars($self . "?" . http_build_query(array_filter(["q" => trim($query), "sort" => "year"]))) ?>">по году</a>
     | <a href="<?= htmlspecialchars($self . (trim($query) !== "" ? "?" . http_build_query(["q" => $query]) : "")) ?>">сбросить</a></p>

  <?php foreach ($found as $index => $item): ?>
    <?= $item->render($index, $qs) ?>
  <?php endforeach; ?>
</body></html>
