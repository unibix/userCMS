<main id="main" class="main news">
    <h1 class="page_name"><?=$page_header?></h1><br>
	<div class="btn-group"><a class="btn btn-secondary" href="<?=$back_url?>">Назад</a></div>
    <?php
    if (isset($new_item_url)) {
        if (!empty($front_end_component_url)) echo '
        <div class="alert alert-success" role="alert">
            <p>Сохранено. Посмотреть на сайте: <a href="'.SITE_URL.'/'.$front_end_component_url.$new_item_url.'">'.SITE_URL.'/'.$front_end_component_url.$new_item_url.'</a></p>
        </div>';
        else echo '
        <div class="alert alert-success" role="alert">
            <p>Сохранено. Активируйте компонент чтобы посетители сайта смогли увидеть ваши публикации.</a></p>
        </div>';
    }
    if (!empty($errors)) echo '
        <div class="alert alert-danger" role="alert">
            <p>'.implode('<br>', $errors).'</p>
        </div>';
    ?> 
    <div id="add_tabs" class="tabs">
        <ul>
            <li><a class="tab_main active">Основное</a></li>
            <li><a class="tab_seo">SEO</a></li>
        </ul>
    </div>
    <form action="<?=$_SERVER['REQUEST_URI']?>" method="POST" enctype="multipart/form-data">
        <div id="tabs_content">
            <div id="tab_main" style="display: block;">
                <div class="form-group">
                    <label for="item_header">Заголовок</label>
                    <input id="item_header" type="text" name="item[header]" value="<?=$item['header']?>">
                </div>
                <?php if ($item['is_category'] == 0) { ?>
                <div class="form-group">
                    <label for="item_photo">Главное фото.</label>
                    <?php if (!empty($item['photo'])) { ?>
                    <div class="form-options">
                        <div class="form-check">
                            <input id="item_remove_photo" type="checkbox" name="remove_photo">
                            <label for="item_remove_photo">Удалить фото</label>
                        </div>
                    </div>
                    <?php } ?>
                    <input id="item_photo" type="file" name="photo">
                </div>
                <?php } ?>
                <div class="form-group">
                    <label for="item_overview">Краткий обзор</label>
                    <textarea id="item_overview" name="item[overview]"><?=$item['overview']?></textarea>
                </div>
                <div class="form-group">
                    <label for="item_text">Текст</label>
                    <textarea class="wysiwyg" id="item_text" name="item[text]" rows="40"><?=$item['text']?></textarea>
                </div>
                <div class="form-group">
                    <label for="item_date_publish">Дата публикации (до этой даты посетители сайта не будут видеть эту информацию)</label>
                    <input id="item_date_publish" type="text" name="item[date_publish]" value="<?=date('d.m.Y H:i', (int)$item['date_publish'])?>">
                </div>
                <div class="form-group">
                    <label for="item_parent_id">Поместить в категорию</label>
                    <select id="item_parent_id" name="item[parent_id]">
                    <?php foreach ($available_parents as $parent) {
                        echo '<option';
                        if ($parent['id'] == $item['parent_id']) echo ' selected';
                        echo ' value="'.$parent['id'].'">'.$parent['header'].'</option>';
                    } ?>
                    </select>
                </div>
            </div>
            <div id="tab_seo">
                <div class="form-group">
                    <label for="item_url">URL (не должен совпадать с уже имеющимися URL в этой категории)</label>
                    <input id="item_url" type="text" name="item[url]" value="<?=$item['url']?>">
                </div>
                <div class="form-group">
                    <label for="item_title">Title</label>
                    <input id="item_title" type="text" name="item[title]" value="<?=$item['title']?>">
                </div>
                <div class="form-group">
                    <label for="item_keywords">Keywords</label>
                    <input id="item_keywords" type="text" name="item[keywords]" value="<?=$item['keywords']?>">
                </div>
                <div class="form-group">
                    <label for="item_description">Description</label>
                    <input id="item_description" type="text" name="item[description]" value="<?=$item['description']?>">
                </div>
            </div>
        </div>
        <div class="btn-group">
            <input type="hidden" name="back_url" value="<?=$back_url?>">
            <input type="hidden" name="item[id]" value="<?=$item['id']?>">
            <input type="submit" name="save" value="Сохранить" class="btn btn-primary">
        </div>
    </form>
</main>
