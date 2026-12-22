import React from 'react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import FormSelect from '@/Components/Form/FormSelect';
import { useForm,Link } from '@inertiajs/react';
import SaveButton from '@/Components/Buttons/SaveButton';
import {MdArrowBack} from 'react-icons/md'
const Store = ({setting}) => {

    const settingsForm = useForm({

        theme:setting?.theme || 'light',
    });


   const changeTheme = (e) => {
    const root = window.document.documentElement;
    const selected = e.target.value;

    // Remove all theme classes
    root.classList.remove('dark', 'light');

    if (selected === 'system') {
        // Detect system theme
        const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        root.classList.add(prefersDark ? 'dark' : 'light');
    } else {
        root.classList.add(selected);
    }

    settingsForm.setData('theme',selected);

   }
   const saveSetting = (e) => {
    e.preventDefault();
    settingsForm.post(route('settings.store'));
   }

    const themes=[
        {id:'light',name:'Light'},
        {id:'dark',name:'Dark'},
        {id:'system',name:'System'},
        ]
    return (
       <DashboardLayout head={'Settings'}>

        <CardContainer >
            <div  className='flex items-center justify-start gap-x-2'>
              
                                 <Link href={route('dashboard')} className=""><MdArrowBack className='text-4xl hover:scale-105 text-mainColor' /></Link>

                <h1 className="text-2xl sm:text-3xl font-bold text-mainColor mt-2 mb-4">
                
                Settings
                </h1>
            </div>
           
       
            <section  >
              <div>
                <FormSelect id={'theme'} label={'Theme'} options={themes} width='w-full sm:w-64' value={settingsForm.data.theme} onChange={changeTheme}/>
              </div>
              <div className='flex justify-end mt-5'>
                <SaveButton onClick={saveSetting}>Save</SaveButton>
              </div>
            </section>
        </CardContainer>

       </DashboardLayout>

    );
}

export default Store;
