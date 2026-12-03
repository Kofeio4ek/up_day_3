<?php
// To-Do список на PHP (ООП). Весь проект — один файл index.php.
// Данные хранятся в файле tasks.json рядом с index.php.

// ---------------------------------------------------------
// Шаг 2 (+ самостоятельная работа 1 и 4): класс Task
// ---------------------------------------------------------
class Task {
    const PRIORITY_NORMAL    = "normal";
    const PRIORITY_IMPORTANT = "important";

    public $id;
    public $title;
    public $done = false;                          // по умолчанию задача не выполнена
    public $priority = self::PRIORITY_NORMAL;      // приоритет: обычный / важный
    public $createdAt;                             // дата создания

    public function __construct($id, $title, $priority = self::PRIORITY_NORMAL, $createdAt = null) {
        $this->id        = $id;
        $this->title     = $title;
        $this->priority  = $priority === self::PRIORITY_IMPORTANT
            ? self::PRIORITY_IMPORTANT
            : self::PRIORITY_NORMAL;
        $this->createdAt = $createdAt ?? date("d.m.Y H:i");
    }

    // переключить статус "выполнено / не выполнено"
    public function toggle() {
        $this->done = !$this->done;
    }

    public function isImportant() {
        return $this->priority === self::PRIORITY_IMPORTANT;
    }

    // превратить объект в массив (понадобится для сохранения в файл)
    public function toArray() {
        return [
            "id"        => $this->id,
            "title"     => $this->title,
            "done"      => $this->done,
            "priority"  => $this->priority,
            "createdAt" => $this->createdAt,
        ];
    }

    // восстановить объект из массива (статический метод-фабрика)
    // ?? даёт значения по умолчанию для старых записей без новых полей
    public static function fromArray($a) {
        $task = new Task(
            $a["id"],
            $a["title"],
            $a["priority"] ?? self::PRIORITY_NORMAL,
            $a["createdAt"] ?? null
        );
        $task->done = $a["done"];
        return $task;
    }
}

// ---------------------------------------------------------
// Шаги 3 и 4 (+ самостоятельная работа 2, 3, 4): класс TaskList
// ---------------------------------------------------------
class TaskList {
    private $tasks = [];                                    // массив объектов Task
    private $file = __DIR__ . "/tasks.json";                // файл-хранилище

    public function add(Task $t) {
        $this->tasks[] = $t;
    }

    public function all() {
        return $this->tasks;
    }

    // id для новой задачи: максимальный существующий + 1
    public function nextId() {
        $max = 0;
        foreach ($this->tasks as $t) {
            if ($t->id > $max) $max = $t->id;
        }
        return $max + 1;
    }

    public function find($id) {
        foreach ($this->tasks as $t) {
            if ($t->id === $id) return $t;
        }
        return null;
    }

    public function remove($id) {
        $this->tasks = array_values(array_filter(
            $this->tasks,
            fn($t) => $t->id !== $id
        ));
    }

    // количество выполненных задач
    public function countDone() {
        $n = 0;
        foreach ($this->tasks as $t) {
            if ($t->done) $n++;
        }
        return $n;
    }

    // фильтр: all | active | done
    public function filter($mode) {
        switch ($mode) {
            case "active":
                $result = array_filter($this->tasks, fn($t) => !$t->done);
                break;
            case "done":
                $result = array_filter($this->tasks, fn($t) => $t->done);
                break;
            default:
                $result = $this->tasks;
        }
        return array_values($result);
    }

    // сортировка: важные невыполненные → обычные невыполненные → выполненные
    public static function sortTasks(array $tasks) {
        usort($tasks, function ($a, $b) {
            return self::rank($a) <=> self::rank($b);
        });
        return $tasks;
    }

    private static function rank(Task $t) {
        if ($t->done) return 2;
        return $t->isImportant() ? 0 : 1;
    }

    public function save() {
        $data = [];
        foreach ($this->tasks as $t) {
            $data[] = $t->toArray();
        }
        file_put_contents(
            $this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $this->tasks[] = Task::fromArray($a);
        }
    }
}

// ---------------------------------------------------------
// Шаг 5: обработка действий пользователя («контроллер»)
// ---------------------------------------------------------
$list = new TaskList();
$list->load();

// текущий фильтр (допустимы только три значения)
$filter = $_GET["filter"] ?? "all";
if (!in_array($filter, ["all", "active", "done"], true)) {
    $filter = "all";
}
// ссылка на страницу с сохранением выбранного фильтра
$back = "index.php" . ($filter !== "all" ? "?filter=" . $filter : "");

// 1. Добавление задачи (форма отправлена методом POST)
if (isset($_POST["title"]) && trim($_POST["title"]) !== "") {
    $priority = $_POST["priority"] ?? Task::PRIORITY_NORMAL;
    $list->add(new Task($list->nextId(), trim($_POST["title"]), $priority));
    $list->save();
    header("Location: " . $back);   // POST-Redirect-GET: F5 не продублирует задачу
    exit;
}

// 2. Переключение статуса (ссылка ?toggle=ID)
if (isset($_GET["toggle"])) {
    $task = $list->find((int)$_GET["toggle"]);
    if ($task) {
        $task->toggle();
        $list->save();
    }
    header("Location: " . $back);
    exit;
}

// 3. Удаление (ссылка ?delete=ID)
if (isset($_GET["delete"])) {
    $list->remove((int)$_GET["delete"]);
    $list->save();
    header("Location: " . $back);
    exit;
}

// данные для вывода: фильтр, затем сортировка
$visible = TaskList::sortTasks($list->filter($filter));
$total   = count($list->all());
$done    = $list->countDone();
$left    = $total - $done;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <title>Мой список задач</title>
  <style>
    body { font-family: sans-serif; max-width: 600px; margin: 30px auto; }
    .done { text-decoration: line-through; color: gray; }
    li { margin: 6px 0; }
    a { color: #047857; text-decoration: none; margin-left: 8px; }
    .stats { color: #444; margin-bottom: 12px; }
    .filters a { margin-left: 0; margin-right: 10px; }
    .filters a.active { font-weight: bold; text-decoration: underline; }
    .date { display: block; color: gray; font-size: 12px; text-decoration: none; }
  </style>
</head>
<body>
  <h1>Мой список задач</h1>

  <!-- Самостоятельная работа 2: счётчик -->
  <div class="stats">Всего задач: <?= $total ?>, выполнено: <?= $done ?>, осталось: <?= $left ?></div>

  <!-- Шаг 6 + приоритет: форма добавления -->
  <form method="post" action="<?= htmlspecialchars($back) ?>">
    <input type="text" name="title" placeholder="Новая задача..." required>
    <select name="priority">
      <option value="normal">Обычный</option>
      <option value="important">Важный</option>
    </select>
    <button type="submit">Добавить</button>
  </form>

  <!-- Самостоятельная работа 3: фильтр -->
  <p class="filters">
    <a href="?filter=all"    class="<?= $filter === "all"    ? "active" : "" ?>">Все</a>
    <a href="?filter=active" class="<?= $filter === "active" ? "active" : "" ?>">Активные</a>
    <a href="?filter=done"   class="<?= $filter === "done"   ? "active" : "" ?>">Выполненные</a>
  </p>

  <ul>
  <?php foreach ($visible as $t): ?>
    <li>
      <span class="<?= $t->done ? "done" : "" ?>">
        <?= $t->isImportant() ? "🔥 " : "" ?><?= htmlspecialchars($t->title) ?>
      </span>
      <a href="?toggle=<?= $t->id ?>&filter=<?= $filter ?>">✓</a>
      <a href="?delete=<?= $t->id ?>&filter=<?= $filter ?>">✖</a>
      <span class="date"><?= htmlspecialchars($t->createdAt) ?></span>
    </li>
  <?php endforeach; ?>
  </ul>

  <?php if (count($visible) === 0): ?>
    <p><?= $total === 0 ? "Пока задач нет. Добавьте первую!" : "В этом разделе задач нет." ?></p>
  <?php endif; ?>
</body>
</html>
