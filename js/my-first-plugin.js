// There was an error here "$ is not a function", using the $ parameter and jQuery instead to fix for whole document 
jQuery(document).ready(function($) {

    // Function that allows to fetch all the tasks (avaliable for the particular user - but this is handled on the server side php)
    function getTasks() {
        // Creating data object to later use in the post request
        const data = {
            action: 'firstplugin_get_tasks',
            _ajax_nonce: todojs_obj.nonce
        };
        // The post request. If sucessfull, update the #todo-items unordered list
        $.post(todojs_obj.ajax_url, data, function(response) {
            if (response.success) {
                const tasks = response.data.tasks;
                tasks.forEach(task => { appendTask(task) });
            } else {
                //alert('Error: ' + response.data.message);
                // Do nothing because it is ok to have no tasks
            }
        });
    };
    getTasks(); // Initial task list update

    // On form submition (client side, when the button is pressed)
    $('#todo-form').on('submit', function(event) {
        event.preventDefault(); // No page reload
        const taskTitle = $(this).find('input[name="task_title"]').val(); // Getting the task title from the input

        const data = {  // Creating a data object, that we will later use in the post request
            action: 'firstplugin_add_task',
            _ajax_nonce: todojs_obj.nonce,
            task_title: taskTitle
        };

        // Posting the data object using the URL of ajax_url from admin-ajax.php
        // (connecting to the server side php ajax handler)
        $.post(todojs_obj.ajax_url, data, function(response) {
            if (response.success) {
                // Adding the new task to the list if the request is successfull
                appendTask(response.data.task)
                // Clearing the input
                $('#todo-form').find('input[name="task_title"]').val('');
            } else {
                alert('Error: ' + response.data.message);
            }
        });
    });

    // This function adds all the tasks to the #todo-list, after the page is loaded
    function appendTask(task) {
        let taskClass = task.is_completed == "1" ? "completed" : "uncompleted";
        let taskHTML =
            '<li class="' + taskClass + '" data-task-id="' + task.id + '">' +
                '<span class="task-title">' + task.task_title + '</span>' +
                '<span class="discard-button">X</span>' +
            '</li>';
        $('#todo-items').prepend(taskHTML);
    }

    // Task discard functionality - an event listener on the discard-button class
    $('#todo-items').on('click', '.discard-button', function(event) {
        event.stopPropagation();    // So the click only affects the discard button
        const listItem = $(this).closest('li');
        const taskId = listItem.data('task-id'); // Getting the data-task-id which is just the id from the database
        
        // Creating the data object to later use in the post request
        const data = {
            action: 'firstplugin_delete_task',
            _ajax_nonce: todojs_obj.nonce,
            task_id: taskId
        };
        // AJAX post request
        $.post(todojs_obj.ajax_url, data, function(response) {
            if (response.success) {
                listItem.remove(); // Remove the <li> if successful
            } else {
                alert('Error: ' + response.data.message);
            }
        });
    });

    // Task status toggle functionality - an event listener on the li element
    $('#todo-items').on('click', 'li', function() {
        const listItem = $(this);
        const taskId = listItem.data('task-id'); // Getting the data-task-id which is just the id from the database
        const isCompleted = listItem.hasClass('completed'); // If the task is completed

        // As usual creating the data object to later use in the post request
        const data = {
            action: 'firstplugin_toggle_task',
            _ajax_nonce: todojs_obj.nonce,
            task_id: taskId,
            is_completed: isCompleted ? 0 : 1 // Reversed, so that this represents a new value
        };
        // AJAX post request
        $.post(todojs_obj.ajax_url, data, function(response) {
            if (response.success) {
                listItem.toggleClass('completed uncompleted'); // Change the class on the li
                sortTasks(); // I want the completed tasks at the bottom, so we need to sort on success
            } else {
                alert('Error: ' + response.data.message);
            }
        });
    });

    // Sorting the tasks, with the purpose of having the completed ones below and uncompleted above
    function sortTasks() {
        const todoList = $('#todo-items');
        const completedTasks = todoList.find('li.completed');
        const uncompletedTasks = todoList.find('li.uncompleted');
        todoList.empty().append(uncompletedTasks).append(completedTasks);
    }

});